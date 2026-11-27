<?php

namespace Tests\Feature\Support\Services;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Attachment;
use App\Models\Support\Category;
use App\Models\Support\Event;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\TicketEventRecorder;
use App\Services\Support\TicketNotificationService;
use App\Services\Support\TicketService;
use App\Services\Support\TicketSlaService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Pruebas adversariales de TicketService::create() escritas desde la especificación. */
class TicketServiceCreateTest extends ServiceTestCase
{
    private const DESC = 'Descripción suficientemente larga para el ticket';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function svc(): TicketService
    {
        return app(TicketService::class);
    }

    /**
     * @param  array<mixed>  $over
     * @return array<mixed>
     */
    private function data(array $over = []): array
    {
        return array_merge([
            'category_id' => $this->category->id,
            'subject' => 'No carga la pantalla',
            'description' => self::DESC,
            'extra_data' => ['screen' => 'Solicitudes'],
        ], $over);
    }

    /**
     * @param  array<mixed>  $files
     * @param  array<mixed>  $over
     */
    private function create(array $over = [], ?User $user = null, array $files = []): Ticket
    {
        return $this->svc()->create($user ?? $this->makeUser(), $this->data($over), $files);
    }

    /**
     * @param  array<mixed>  $files
     * @param  array<mixed>  $over
     */
    private function assertRejected(array $over, ?string $messagePart = null, array $files = []): void
    {
        try {
            $this->create($over, null, $files);
            $this->fail('Se esperaba DomainException.');
        } catch (\DomainException $e) {
            if ($messagePart !== null) {
                $this->assertStringContainsString($messagePart, $e->getMessage());
            }
        }
        $this->assertNothingPersisted();
    }

    private function assertNothingPersisted(): void
    {
        $this->assertSame(0, Ticket::count());
        $this->assertSame(0, Event::count());
        $this->assertSame(0, Attachment::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @param  array<mixed>  $fields */
    private function categoryWith(array $fields): Category
    {
        return Category::create([
            'name' => 'Con campos '.uniqid(),
            'active' => true,
            'first_response_hours' => 4,
            'form_fields' => $fields,
        ]);
    }

    private function pngFile(string $name = 'captura.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    // ---------- Resultado base ----------

    public function test_cualquier_usuario_sin_permisos_crea_con_los_valores_por_defecto(): void
    {
        $user = $this->makeUser();
        Carbon::setTestNow(Carbon::parse('2026-11-09 10:00:00'));

        $t = $this->svc()->create($user, $this->data());
        $t = $t->fresh();

        $this->assertSame(TicketStatus::Open, $t->status);
        $this->assertNull($t->priority);
        $this->assertNull($t->assigned_to);
        $this->assertSame($user->id, $t->requester_id);
        $this->assertSame('TCK-'.str_pad((string) $t->id, 6, '0', STR_PAD_LEFT), $t->code);
        $this->assertSame(0, (int) $t->reopened_count);
        $this->assertTrue($t->last_activity_at->equalTo(now()));
        $this->assertSame($this->category->id, $t->category_id);
        $this->assertNull($t->related_ticket_id);
    }

    public function test_el_cliente_no_fija_prioridad_estado_ni_asignado(): void
    {
        $agent = $this->makeAgent();
        $t = $this->create([
            'priority' => 'urgent',
            'status' => 'resolved',
            'assigned_to' => $agent->id,
            'code' => 'HACK-1',
            'requester_id' => $agent->id,
            'reopened_count' => 9,
        ])->fresh();

        $this->assertSame(TicketStatus::Open, $t->status);
        $this->assertNull($t->priority);
        $this->assertNull($t->assigned_to);
        $this->assertStringStartsWith('TCK-', $t->code);
        $this->assertNotSame($agent->id, $t->requester_id);
        $this->assertSame(0, (int) $t->reopened_count);
    }

    public function test_first_response_due_at_coincide_con_el_servicio_de_sla(): void
    {
        foreach (['2026-11-09 10:00:00', '2026-11-13 17:30:00', '2026-11-14 12:00:00', '2026-11-15 23:59:00'] as $when) {
            Carbon::setTestNow(Carbon::parse($when));
            $expected = app(TicketSlaService::class)->firstResponseDue($this->category, now());

            $t = $this->create()->fresh();

            $this->assertTrue($t->first_response_due_at->equalTo($expected), "SLA distinto para {$when}");
        }
    }

    public function test_asunto_y_descripcion_se_guardan_recortados(): void
    {
        $t = $this->create(['subject' => "   Asunto con espacios \n", 'description' => "\n  ".self::DESC."  \t"])->fresh();

        $this->assertSame('Asunto con espacios', $t->subject);
        $this->assertSame(self::DESC, $t->description);
    }

    public function test_se_escribe_evento_created_con_el_solicitante_como_actor(): void
    {
        $user = $this->makeUser();
        $t = $this->svc()->create($user, $this->data());

        $events = Event::where('ticket_id', $t->id)->get();
        $this->assertCount(1, $events);
        $this->assertSame('created', $events[0]->type);
        $this->assertSame($user->id, $events[0]->actor_id);
    }

    public function test_dos_tickets_seguidos_tienen_codigos_distintos_y_consecutivos(): void
    {
        $user = $this->makeUser();
        $a = $this->svc()->create($user, $this->data());
        $b = $this->svc()->create($user, $this->data());

        $this->assertNotSame($a->code, $b->code);
        $this->assertSame($a->id + 1, $b->id);
        $this->assertSame('TCK-'.str_pad((string) ($a->id + 1), 6, '0', STR_PAD_LEFT), $b->code);
    }

    public function test_el_codigo_nunca_se_repite_en_muchas_creaciones(): void
    {
        $user = $this->makeUser();
        $codes = [];
        for ($i = 0; $i < 15; $i++) {
            $codes[] = $this->svc()->create($user, $this->data())->code;
        }

        $this->assertCount(15, array_unique($codes));
    }

    public function test_asunto_con_html_se_guarda_tal_cual(): void
    {
        $subject = '<script>alert("x")</script> <b>negrita</b> & más';
        $t = $this->create(['subject' => $subject])->fresh();

        $this->assertSame($subject, $t->subject);
    }

    // ---------- Categoría ----------

    public function test_categoria_inexistente_inactiva_o_vacia_se_rechaza(): void
    {
        $inactive = Category::create(['name' => 'Inactiva', 'active' => false, 'first_response_hours' => 4, 'form_fields' => []]);

        foreach ([99999, $inactive->id, 0, '', null, 'abc', '0', [], -1] as $value) {
            try {
                $this->create(['category_id' => $value]);
                $this->fail('Categoría aceptada: '.json_encode($value));
            } catch (\DomainException $e) {
                $this->assertSame('La categoría seleccionada no está disponible.', $e->getMessage());
            }
        }
        $this->assertNothingPersisted();
    }

    public function test_sin_category_id_se_rechaza(): void
    {
        $data = $this->data();
        unset($data['category_id']);

        $this->expectException(\DomainException::class);
        $this->svc()->create($this->makeUser(), $data);
    }

    // ---------- Asunto ----------

    public function test_asunto_limites(): void
    {
        $ok = $this->create(['subject' => str_repeat('a', 150)]);
        $this->assertSame(150, mb_strlen($ok->fresh()->subject));
        Ticket::query()->delete();
        Event::query()->delete();

        $this->assertRejected(['subject' => str_repeat('a', 151)], 'asunto');
        $this->assertRejected(['subject' => ''], 'asunto');
        $this->assertRejected(['subject' => "   \n\t "], 'asunto');
        $this->assertRejected(['subject' => null], 'asunto');
        $this->assertRejected(['subject' => ' '.str_repeat('a', 151).' '], 'asunto');
    }

    public function test_asunto_cuenta_caracteres_multibyte(): void
    {
        $t = $this->create(['subject' => str_repeat('ñ', 150)]);
        $this->assertSame(str_repeat('ñ', 150), $t->fresh()->subject);
        Ticket::query()->delete();
        Event::query()->delete();

        $this->assertRejected(['subject' => str_repeat('ñ', 151)]);
    }

    public function test_asunto_con_espacios_alrededor_que_recortados_cabe_se_acepta(): void
    {
        $t = $this->create(['subject' => '  '.str_repeat('a', 150).'  ']);

        $this->assertSame(150, mb_strlen($t->fresh()->subject));
    }

    // ---------- Descripción ----------

    public function test_descripcion_limites(): void
    {
        $this->assertRejected(['description' => str_repeat('a', 19)], 'descripción');
        $this->assertRejected(['description' => '   '.str_repeat('a', 19).'   '], 'descripción');
        $this->assertRejected(['description' => ''], 'descripción');
        $this->assertRejected(['description' => null], 'descripción');
        $this->assertRejected(['description' => str_repeat('a', 10001)], 'descripción');

        $min = $this->create(['description' => str_repeat('a', 20)]);
        $this->assertSame(20, mb_strlen($min->fresh()->description));
        $max = $this->create(['description' => str_repeat('a', 10000)]);
        $this->assertSame(10000, mb_strlen($max->fresh()->description));
    }

    public function test_descripcion_cuenta_caracteres_no_bytes(): void
    {
        // 20 caracteres, 40 bytes.
        $accents = str_repeat('é', 20);
        $this->assertSame($accents, $this->create(['description' => $accents])->fresh()->description);
        Ticket::query()->delete();
        Event::query()->delete();

        // 19 caracteres (emojis de 4 bytes = 76 bytes) siguen siendo insuficientes.
        $this->assertRejected(['description' => str_repeat('😀', 19)], 'descripción');

        // 10000 caracteres multibyte (> 10000 bytes) valen; 10001 no.
        $big = str_repeat('ñ', 10000);
        $this->assertSame(10000, mb_strlen($this->create(['description' => $big])->fresh()->description));
        Ticket::query()->delete();
        Event::query()->delete();
        $this->assertRejected(['description' => str_repeat('ñ', 10001)]);
    }

    // ---------- extra_data ----------

    public function test_campo_requerido_ausente_vacio_o_espacios_menciona_la_etiqueta(): void
    {
        foreach ([[], ['screen' => ''], ['screen' => '   '], ['screen' => null], ['screen' => ['a']]] as $extra) {
            $this->assertRejected(['extra_data' => $extra], '«Pantalla»');
        }
    }

    public function test_extra_data_ausente_o_no_array_con_campo_requerido_falla(): void
    {
        $data = $this->data();
        unset($data['extra_data']);

        try {
            $this->svc()->create($this->makeUser(), $data);
            $this->fail('Se esperaba DomainException.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('«Pantalla»', $e->getMessage());
        }
        $this->assertNothingPersisted();
    }

    public function test_claves_desconocidas_se_descartan_y_valores_se_recortan(): void
    {
        $t = $this->create(['extra_data' => ['screen' => '  Solicitudes  ', 'evil' => 'x', 'priority' => 'urgent']])->fresh();

        $this->assertSame(['screen' => 'Solicitudes'], $t->extra_data);
    }

    public function test_tipos_de_campo_validos_se_guardan_normalizados(): void
    {
        $cat = $this->categoryWith([
            ['key' => 'qty', 'label' => 'Cantidad', 'type' => 'number', 'required' => true],
            ['key' => 'mail', 'label' => 'Correo', 'type' => 'email', 'required' => true],
            ['key' => 'day', 'label' => 'Fecha', 'type' => 'date', 'required' => true],
            ['key' => 'kind', 'label' => 'Tipo', 'type' => 'select', 'required' => true, 'options' => ['A', 'B']],
            ['key' => 'note', 'label' => 'Nota', 'type' => 'text', 'required' => false],
        ]);

        $t = $this->create([
            'category_id' => $cat->id,
            'extra_data' => ['qty' => ' 42 ', 'mail' => ' a@b.co ', 'day' => '2026-02-28', 'kind' => 'B', 'note' => '   '],
        ])->fresh();

        $this->assertSame(42, $t->extra_data['qty']);
        $this->assertSame('a@b.co', $t->extra_data['mail']);
        $this->assertSame('2026-02-28', $t->extra_data['day']);
        $this->assertSame('B', $t->extra_data['kind']);
        $this->assertArrayNotHasKey('note', $t->extra_data);
    }

    public function test_number_se_guarda_como_numero_decimal(): void
    {
        $cat = $this->categoryWith([['key' => 'qty', 'label' => 'Cantidad', 'type' => 'number', 'required' => true]]);

        $t = $this->create(['category_id' => $cat->id, 'extra_data' => ['qty' => '3.5']])->fresh();

        $this->assertSame(3.5, $t->extra_data['qty']);
    }

    public function test_valores_invalidos_por_tipo_se_rechazan(): void
    {
        $cat = $this->categoryWith([
            ['key' => 'qty', 'label' => 'Cantidad', 'type' => 'number', 'required' => false],
            ['key' => 'mail', 'label' => 'Correo', 'type' => 'email', 'required' => false],
            ['key' => 'day', 'label' => 'Fecha', 'type' => 'date', 'required' => false],
            ['key' => 'kind', 'label' => 'Tipo', 'type' => 'select', 'required' => false, 'options' => ['A', 'B']],
        ]);

        foreach ([
            ['qty', 'abc', 'Cantidad'], ['qty', '12abc', 'Cantidad'], ['qty', 'NaN', 'Cantidad'],
            ['mail', 'no-es-correo', 'Correo'], ['mail', 'a@', 'Correo'], ['mail', 'a b@c.com', 'Correo'],
            ['day', '2026-02-30', 'Fecha'], ['day', '30/02/2026', 'Fecha'], ['day', '2026-2-3', 'Fecha'],
            ['day', 'hoy', 'Fecha'], ['day', '2026-13-01', 'Fecha'], ['day', '2026-11-06 10:00', 'Fecha'],
            ['kind', 'C', 'Tipo'], ['kind', 'a', 'Tipo'],
        ] as [$key, $value, $label]) {
            try {
                $this->create(['category_id' => $cat->id, 'extra_data' => [$key => $value]]);
                $this->fail("Se aceptó {$key}={$value}");
            } catch (\DomainException $e) {
                $this->assertStringContainsString("«{$label}»", $e->getMessage(), "{$key}={$value}");
            }
        }
        $this->assertNothingPersisted();
    }

    public function test_valores_no_escalares_en_campo_opcional_o_requerido_se_rechazan(): void
    {
        $cat = $this->categoryWith([['key' => 'note', 'label' => 'Nota', 'type' => 'text', 'required' => false]]);

        // BUG CONOCIDO (TicketService::validateExtraData): is_array() se trata como vacío y se omite en silencio.
        // Un array en un campo opcional no debe guardarse como valor ni pasar silenciosamente con datos.
        $this->assertRejected(['category_id' => $cat->id, 'extra_data' => ['note' => ['x', 'y']]], '«Nota»');
        $this->assertRejected(['extra_data' => ['screen' => ['x']]], '«Pantalla»');
        $this->assertRejected(['extra_data' => ['screen' => ['a' => ['b']]]], '«Pantalla»');
    }

    public function test_longitud_maxima_de_2000_en_extra_data(): void
    {
        $this->assertRejected(['extra_data' => ['screen' => str_repeat('a', 2001)]], '«Pantalla»');

        $t = $this->create(['extra_data' => ['screen' => str_repeat('a', 2000)]]);
        $this->assertSame(2000, mb_strlen($t->fresh()->extra_data['screen']));
    }

    public function test_opcionales_vacios_dejan_extra_data_null(): void
    {
        $cat = $this->categoryWith([['key' => 'note', 'label' => 'Nota', 'type' => 'text', 'required' => false]]);

        $t = $this->create(['category_id' => $cat->id, 'extra_data' => ['note' => '  ', 'otro' => 'x']])->fresh();

        $this->assertNull($t->extra_data);
    }

    public function test_categoria_sin_form_fields_acepta_extra_data_y_no_guarda_nada(): void
    {
        foreach ([null, []] as $fields) {
            $cat = Category::create(['name' => 'Sin campos '.uniqid(), 'active' => true, 'first_response_hours' => 4, 'form_fields' => $fields]);

            $t = $this->create(['category_id' => $cat->id, 'extra_data' => ['screen' => 'x', 'a' => ['b']]])->fresh();

            $this->assertNull($t->extra_data);
        }
    }

    public function test_extra_data_no_array_no_rompe_con_categoria_sin_campos(): void
    {
        $cat = Category::create(['name' => 'Sin campos', 'active' => true, 'first_response_hours' => 4, 'form_fields' => []]);

        $t = $this->create(['category_id' => $cat->id, 'extra_data' => 'texto suelto'])->fresh();

        $this->assertNull($t->extra_data);
    }

    // ---------- Ticket relacionado ----------

    private function closedTicketOf(User $user): Ticket
    {
        return $this->makeTicket($user, ['status' => TicketStatus::Closed]);
    }

    public function test_relacionado_cerrado_del_mismo_solicitante_se_guarda_en_ticket_y_evento(): void
    {
        $user = $this->makeUser();
        $closed = $this->closedTicketOf($user);

        $t = $this->svc()->create($user, $this->data(['related_ticket_id' => $closed->id]))->fresh();

        $this->assertSame($closed->id, $t->related_ticket_id);
        $meta = Event::where('ticket_id', $t->id)->where('type', 'created')->firstOrFail()->meta;
        $this->assertSame($closed->id, (int) $meta['related_ticket_id']);
    }

    public function test_relacionado_como_string_numerico_funciona(): void
    {
        $user = $this->makeUser();
        $closed = $this->closedTicketOf($user);

        $t = $this->svc()->create($user, $this->data(['related_ticket_id' => (string) $closed->id]));

        $this->assertSame($closed->id, $t->fresh()->related_ticket_id);
    }

    public function test_relacionado_nulo_vacio_o_cero_es_sin_relacion(): void
    {
        foreach ([null, '', 0, '0'] as $value) {
            $t = $this->create(['related_ticket_id' => $value])->fresh();
            $this->assertNull($t->related_ticket_id);
            $meta = Event::where('ticket_id', $t->id)->firstOrFail()->meta;
            $this->assertArrayNotHasKey('related_ticket_id', $meta ?? []);
        }
    }

    public function test_relacionado_invalido_mismo_mensaje_sin_revelar_existencia(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $othersClosed = $this->closedTicketOf($other);
        $ownOpen = $this->makeTicket($user);
        $ownResolved = $this->makeTicket($user, ['status' => TicketStatus::Resolved]);
        Ticket::query()->count();

        $messages = [];
        foreach ([99999, $othersClosed->id, $ownOpen->id, $ownResolved->id, 'abc', -5] as $id) {
            try {
                $this->svc()->create($user, $this->data(['related_ticket_id' => $id]));
                $this->fail('Relacionado aceptado: '.json_encode($id));
            } catch (\DomainException $e) {
                $messages[] = $e->getMessage();
            }
        }

        $this->assertSame(['El ticket relacionado no es válido.'], array_values(array_unique($messages)));
        $this->assertSame(3, Ticket::count()); // solo los de preparación
        $this->assertSame(0, Event::count());
    }

    // ---------- Adjuntos ----------

    public function test_adjuntos_validos_se_guardan_en_disco_y_base(): void
    {
        $user = $this->makeUser();
        $t = $this->svc()->create($user, $this->data(), [$this->pngFile()]);

        $this->assertSame(1, Attachment::where('ticket_id', $t->id)->count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_lote_invalido_no_deja_ticket_filas_ni_archivos(): void
    {
        $exe = UploadedFile::fake()->createWithContent('virus.exe', 'MZ....');

        $this->assertRejected([], null, [$this->pngFile(), $exe]);
        $this->assertRejected([], null, [$exe]);
        $this->assertRejected([], null, ['no-es-un-archivo']);
        $this->assertRejected([], null, [UploadedFile::fake()->createWithContent('a.php.png', 'x')]);
    }

    public function test_lote_con_demasiados_archivos_se_rechaza_sin_residuos(): void
    {
        $files = [];
        for ($i = 0; $i < 50; $i++) {
            $files[] = $this->pngFile("f{$i}.png");
        }

        $this->assertRejected([], null, $files);
    }

    public function test_validacion_de_datos_con_adjuntos_validos_no_deja_archivos(): void
    {
        $this->assertRejected(['subject' => ''], null, [$this->pngFile()]);
        $this->assertRejected(['extra_data' => []], null, [$this->pngFile()]);
    }

    public function test_fallo_posterior_a_guardar_archivos_se_relanza_y_no_deja_huerfanos(): void
    {
        $this->mock(TicketEventRecorder::class, function ($mock) {
            $mock->shouldReceive('record')->andThrow(new \RuntimeException('fallo del recorder'));
        });

        try {
            $this->svc()->create($this->makeUser(), $this->data(), [$this->pngFile(), $this->pngFile('b.png')]);
            $this->fail('Se esperaba RuntimeException.');
        } catch (\RuntimeException $e) {
            $this->assertSame('fallo del recorder', $e->getMessage());
        }

        $this->assertNothingPersisted();
    }

    public function test_fallo_del_recorder_sin_adjuntos_tampoco_deja_ticket(): void
    {
        $this->mock(TicketEventRecorder::class, function ($mock) {
            $mock->shouldReceive('record')->andThrow(new \RuntimeException('boom'));
        });

        $this->expectException(\RuntimeException::class);
        try {
            $this->svc()->create($this->makeUser(), $this->data());
        } finally {
            $this->assertNothingPersisted();
        }
    }

    // ---------- Notificaciones ----------

    public function test_notificaciones_se_invocan_una_vez_cada_una_fuera_de_transaccion(): void
    {
        $levels = [];
        $this->mock(TicketNotificationService::class, function ($mock) use (&$levels) {
            $mock->shouldReceive('ticketCreated')->once()->andReturnUsing(function ($ticket) use (&$levels) {
                $levels['created'] = DB::transactionLevel();
                $levels['created_exists'] = Ticket::whereKey($ticket->id)->exists();
            });
            $mock->shouldReceive('newUnassigned')->once()->andReturnUsing(function ($ticket) use (&$levels) {
                $levels['unassigned'] = DB::transactionLevel();
            });
        });

        $this->create();

        $this->assertSame(0, $levels['created']);
        $this->assertSame(0, $levels['unassigned']);
        $this->assertTrue($levels['created_exists']);
    }

    public function test_si_las_notificaciones_lanzan_el_ticket_queda_creado(): void
    {
        $this->mock(TicketNotificationService::class, function ($mock) {
            $mock->shouldReceive('ticketCreated')->once()->andThrow(new \RuntimeException('smtp caído'));
            $mock->shouldReceive('newUnassigned')->once()->andThrow(new \RuntimeException('smtp caído'));
        });

        $t = $this->create();

        $this->assertSame(1, Ticket::count());
        $this->assertSame($t->id, Ticket::firstOrFail()->id);
        $this->assertSame(1, Event::where('type', 'created')->count());
    }

    public function test_si_la_primera_notificacion_lanza_igual_se_intenta_la_segunda(): void
    {
        $this->mock(TicketNotificationService::class, function ($mock) {
            $mock->shouldReceive('ticketCreated')->once()->andThrow(new \RuntimeException('x'));
            $mock->shouldReceive('newUnassigned')->once();
        });

        $this->create();
        $this->assertSame(1, Ticket::count());
    }

    public function test_validacion_fallida_no_notifica(): void
    {
        $this->mock(TicketNotificationService::class, function ($mock) {
            $mock->shouldReceive('ticketCreated')->never();
            $mock->shouldReceive('newUnassigned')->never();
        });

        $this->assertRejected(['subject' => '']);
        $this->assertRejected(['category_id' => 0]);
        $this->assertRejected(['extra_data' => []]);
        $this->assertRejected(['related_ticket_id' => 12345]);
    }

    public function test_fallo_del_recorder_no_notifica(): void
    {
        $this->mock(TicketEventRecorder::class, function ($mock) {
            $mock->shouldReceive('record')->andThrow(new \RuntimeException('boom'));
        });
        $this->mock(TicketNotificationService::class, function ($mock) {
            $mock->shouldReceive('ticketCreated')->never();
            $mock->shouldReceive('newUnassigned')->never();
        });

        try {
            $this->create();
            $this->fail('Se esperaba RuntimeException.');
        } catch (\RuntimeException) {
            $this->assertNothingPersisted();
        }
    }

    public function test_adjuntos_invalidos_no_notifican(): void
    {
        $this->mock(TicketNotificationService::class, function ($mock) {
            $mock->shouldReceive('ticketCreated')->never();
            $mock->shouldReceive('newUnassigned')->never();
        });

        $this->assertRejected([], null, [UploadedFile::fake()->createWithContent('virus.exe', 'MZ')]);
    }
}
