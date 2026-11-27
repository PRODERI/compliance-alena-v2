<?php

namespace Tests\Feature\Support\Services;

use App\Models\Support\Attachment;
use App\Models\Support\Message;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\TicketAttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\Support\SupportTestCase;

class TicketAttachmentServiceTest extends SupportTestCase
{
    private TicketAttachmentService $service;

    private User $user;

    private Ticket $ticket;

    /** @var array<int, string> */
    private array $temp = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        $this->service = new TicketAttachmentService;
        $this->user = $this->makeUser();
        $this->ticket = $this->newTicket();
    }

    protected function tearDown(): void
    {
        foreach ($this->temp as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function newTicket(): Ticket
    {
        return Ticket::create([
            'requester_id' => $this->user->id, 'category_id' => $this->category->id,
            'subject' => 'Asunto', 'description' => 'Descripción suficientemente larga',
        ]);
    }

    /** Archivo real en disco con bytes concretos (el MIME se detecta por contenido). */
    private function realFile(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sup');
        file_put_contents($path, $bytes);
        $this->temp[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }

    /** @param  array<mixed>  $entries */
    private function zipBytes(array $entries = ['hola.txt' => 'hola']): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    private function ooxml(string $folder): string
    {
        return $this->zipBytes([
            '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
            "{$folder}/document.xml" => '<x/>',
        ]);
    }

    private const PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

    private const PNG = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89";

    private const JPEG = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";

    private function assertNothingStored(): void
    {
        $this->assertSame(0, Attachment::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // ---------- Formatos válidos ----------

    public function test_acepta_pdf_png_jpg_jpeg_y_zip(): void
    {
        $files = [
            $this->realFile('a.pdf', self::PDF),
            $this->realFile('b.PNG', self::PNG),
            $this->realFile('c.jpg', self::JPEG),
            $this->realFile('d.jpeg', self::JPEG),
        ];
        $this->setLimit('attachments_max_files', 10);
        $files[] = $this->realFile('e.zip', $this->zipBytes());

        $result = $this->service->store($this->ticket, null, $this->user, $files);

        $this->assertCount(5, $result);
        $this->assertSame(
            ['application/pdf', 'image/png', 'image/jpeg', 'image/jpeg', 'application/zip'],
            $result->pluck('mime')->all()
        );
        $this->assertSame(5, Attachment::count());
    }

    public function test_acepta_office_moderno_como_zip_ooxml(): void
    {
        $this->setLimit('attachments_max_files', 10);

        $result = $this->service->store($this->ticket, null, $this->user, [
            $this->realFile('a.docx', $this->ooxml('word')),
            $this->realFile('b.xlsx', $this->ooxml('xl')),
            $this->realFile('c.pptx', $this->ooxml('ppt')),
        ]);

        $this->assertCount(3, $result);
        foreach ($result as $attachment) {
            $this->assertContains($attachment->mime, [
                'application/zip',
                ...TicketAttachmentService::ALLOWED['docx'],
                ...TicketAttachmentService::ALLOWED['xlsx'],
                ...TicketAttachmentService::ALLOWED['pptx'],
            ]);
        }
    }

    public function test_acepta_office_antiguo_con_cabecera_ole(): void
    {
        $ole = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 512);
        $file = $this->realFile('a.doc', $ole);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        if (! in_array($mime, TicketAttachmentService::ALLOWED['doc'], true)) {
            $this->markTestSkipped("finfo local no identifica la cabecera OLE mínima como documento ({$mime}).");
        }

        $this->assertNull($this->service->check($file));
    }

    public function test_rechaza_rar(): void
    {
        $file = $this->realFile('a.rar', "Rar!\x1a\x07\x00".str_repeat("\x00", 64));

        $this->assertStringContainsString('no es de un tipo permitido', (string) $this->service->check($file));
    }

    private function webmBytes(): string
    {
        // Cabecera EBML con DocType "webm" + relleno.
        return hex2bin('1A45DFA39F4286810142F7810142F2810442F3810842828477656'.'26D4287810442858102').str_repeat("\0", 64);
    }

    public function test_acepta_video_webm_y_mp4_reales(): void
    {
        $mp4 = hex2bin('000000186674797069736f6d0000020069736f6d69736f32').str_repeat("\0", 64);
        $webm = $this->realFile('grabacion-20260101-120000.webm', $this->webmBytes());
        $mp4File = $this->realFile('video.mp4', $mp4);

        foreach ([$webm, $mp4File] as $file) {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
            if (! in_array($mime, ['video/webm', 'video/mp4'], true)) {
                $this->markTestSkipped("finfo local no detecta el video ({$mime}).");
            }
        }

        $result = $this->service->store($this->ticket, null, $this->user, [$webm, $mp4File]);

        $this->assertSame(['video/webm', 'video/mp4'], $result->pluck('mime')->all());
    }

    public function test_acepta_video_mov_del_iphone(): void
    {
        $file = $this->realFile('IMG_0001.mov', hex2bin('0000001466747970717420200000000071742020').str_repeat("\0", 64));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        if ($mime !== 'video/quicktime') {
            $this->markTestSkipped("finfo local no detecta el video ({$mime}).");
        }

        $this->assertNull($this->service->check($file));
    }

    public function test_rechaza_webm_con_contenido_falso(): void
    {
        $file = $this->realFile('grabacion.webm', "<?php echo 'x';".str_repeat('a', 64));

        $this->assertStringContainsString('no corresponde', (string) $this->service->check($file));
        $this->assertNothingStored();
    }

    public function test_rechaza_webm_que_en_realidad_es_otro_formato(): void
    {
        $this->assertNotNull($this->service->check($this->realFile('x.webm', self::PNG)));
        $this->assertNotNull($this->service->check($this->realFile('x.png', $this->webmBytes())));
    }

    public function test_octet_stream_no_esta_permitido_en_ninguna_extension(): void
    {
        foreach (TicketAttachmentService::ALLOWED as $mimes) {
            $this->assertNotContains('application/octet-stream', $mimes);
        }
    }

    // ---------- Rechazos ----------

    public function test_rechaza_extensiones_fuera_de_la_lista_blanca(): void
    {
        foreach (['x.php', 'x.exe', 'x.sh', 'x.txt', 'x', 'x.phtml', 'x.phar'] as $name) {
            $file = $this->realFile($name, 'contenido');
            $this->assertNotNull($this->service->check($file), $name);
        }
    }

    public function test_rechaza_doble_extension_peligrosa_en_cualquier_segmento(): void
    {
        foreach (['x.php.jpg', 'x.phtml.png', 'x.exe.pdf', 'x.sh.zip', 'x.html.pdf', 'x.js.jpg', 'x.bat.png'] as $name) {
            $file = $this->realFile($name, self::PNG);
            $this->assertStringContainsString('extensión no permitida', (string) $this->service->check($file), $name);
        }

        $this->expectException(\DomainException::class);
        $this->service->store($this->ticket, null, $this->user, [$this->realFile('x.php.jpg', self::JPEG)]);
    }

    public function test_rechaza_docx_con_bytes_aleatorios(): void
    {
        $file = $this->realFile('falso.docx', random_bytes(256)."\x00\x01\x02");

        $this->assertStringContainsString('no corresponde', (string) $this->service->check($file));
    }

    public function test_rechaza_zip_cualquiera_disfrazado_de_docx(): void
    {
        $file = $this->realFile('informe.docx', $this->zipBytes(['malware.exe' => 'MZ']));

        $this->assertStringContainsString('no corresponde', (string) $this->service->check($file));
    }

    public function test_rechaza_php_disfrazado_de_jpg(): void
    {
        $file = $this->realFile('foto.jpg', '<?php echo shell_exec($_GET["c"]); ?>');

        $this->assertStringContainsString('no corresponde', (string) $this->service->check($file));
        $this->expectException(\DomainException::class);
        $this->service->store($this->ticket, null, $this->user, [$file]);
    }

    public function test_rechaza_extension_cambiada_a_otro_formato_permitido(): void
    {
        $this->assertNotNull($this->service->check($this->realFile('a.pdf', self::PNG)));
    }

    public function test_rechaza_tamano_excedido(): void
    {
        $this->setLimit('attachments_max_kb', 1);
        $file = $this->realFile('grande.pdf', self::PDF.str_repeat('a', 2048));

        $this->assertStringContainsString('tamaño máximo de 1 KB', (string) $this->service->check($file));
        $this->expectException(\DomainException::class);
        $this->service->store($this->ticket, null, $this->user, [$file]);
    }

    public function test_rechaza_demasiados_archivos(): void
    {
        $files = [];
        for ($i = 0; $i < 6; $i++) {
            $files[] = $this->realFile("a{$i}.pdf", self::PDF);
        }

        try {
            $this->service->store($this->ticket, null, $this->user, $files);
            $this->fail('Debió lanzar DomainException.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('hasta 5 archivos', $e->getMessage());
        }
        $this->assertNothingStored();
    }

    public function test_rechaza_archivo_vacio(): void
    {
        $file = $this->realFile('vacio.pdf', '');

        $this->assertStringContainsString('vacío', (string) $this->service->check($file));
        $this->expectException(\DomainException::class);
        $this->service->store($this->ticket, null, $this->user, [$file]);
    }

    public function test_rechaza_archivo_ilegible(): void
    {
        $file = new UploadedFile('/ruta/inexistente/a.pdf', 'a.pdf', null, UPLOAD_ERR_NO_FILE, true);

        $this->assertStringContainsString('No se pudo leer', (string) $this->service->check($file));
    }

    public function test_lote_parcialmente_invalido_no_guarda_nada(): void
    {
        try {
            $this->service->store($this->ticket, null, $this->user, [
                $this->realFile('ok.pdf', self::PDF),
                $this->realFile('ok.png', self::PNG),
                $this->realFile('malo.exe', 'MZ'),
            ]);
            $this->fail('Debió lanzar DomainException.');
        } catch (\DomainException) {
        }

        $this->assertNothingStored();
    }

    public function test_si_falla_a_mitad_del_lote_limpia_disco_y_base(): void
    {
        $calls = 0;
        Attachment::creating(function () use (&$calls) {
            if (++$calls === 2) {
                throw new \RuntimeException('fallo simulado');
            }
        });

        try {
            $this->service->store($this->ticket, null, $this->user, [
                $this->realFile('a.pdf', self::PDF),
                $this->realFile('b.pdf', self::PDF),
            ]);
            $this->fail('Debió relanzar la excepción.');
        } catch (\RuntimeException $e) {
            $this->assertSame('fallo simulado', $e->getMessage());
        } finally {
            Attachment::flushEventListeners();
        }

        $this->assertNothingStored();
    }

    // ---------- Almacenamiento ----------

    public function test_guarda_con_nombre_aleatorio_en_disco_privado(): void
    {
        $message = $this->newMessage($this->ticket);
        $result = $this->service->store($this->ticket, $message, $this->user, [$this->realFile('Informe Final.PDF', self::PDF)]);

        $attachment = $result->first();
        $this->assertSame($this->ticket->id, $attachment->ticket_id);
        $this->assertSame($message->id, $attachment->message_id);
        $this->assertSame($this->user->getKey(), $attachment->uploaded_by);
        $this->assertSame('local', $attachment->disk);
        $this->assertSame('Informe Final.PDF', $attachment->original_name);
        $this->assertSame('application/pdf', $attachment->mime);
        $this->assertSame(strlen(self::PDF), $attachment->size);

        $this->assertMatchesRegularExpression('#^support/tickets/'.$this->ticket->id.'/[A-Za-z0-9]{40}\.pdf$#', $attachment->path);
        $this->assertStringNotContainsString('Informe', $attachment->path);
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_mensaje_es_opcional(): void
    {
        $attachment = $this->service->store($this->ticket, null, $this->user, [$this->realFile('a.pdf', self::PDF)])->first();

        $this->assertNull($attachment->message_id);
    }

    public function test_sanea_el_nombre_original(): void
    {
        $result = $this->service->store($this->ticket, null, $this->user, [
            $this->realFile('../../x.pdf', self::PDF),
            $this->realFile('..\\..\\y.pdf', self::PDF),
            $this->realFile("co\"mi'llas\x00\x07\n.pdf", self::PDF),
        ]);

        $this->assertSame(['x.pdf', 'y.pdf', 'comillas.pdf'], $result->pluck('original_name')->all());
        foreach ($result as $attachment) {
            $this->assertStringStartsWith("support/tickets/{$this->ticket->id}/", $attachment->path);
            $this->assertStringNotContainsString('..', $attachment->path);
        }
    }

    public function test_limita_el_nombre_original_a_255_caracteres(): void
    {
        $attachment = $this->service->store($this->ticket, null, $this->user, [
            $this->realFile(str_repeat('a', 400).'.pdf', self::PDF),
        ])->first();

        $this->assertLessThanOrEqual(255, mb_strlen($attachment->original_name));
    }

    public function test_rechaza_mensaje_de_otro_ticket(): void
    {
        $otro = $this->newTicket();
        $mensajeAjeno = $this->newMessage($otro);

        try {
            $this->service->store($this->ticket, $mensajeAjeno, $this->user, [$this->realFile('a.pdf', self::PDF)]);
            $this->fail('Debió lanzar DomainException.');
        } catch (\DomainException $e) {
            $this->assertSame('El mensaje no pertenece a este ticket.', $e->getMessage());
        }
        $this->assertNothingStored();
    }

    public function test_discard_borra_los_archivos_del_lote(): void
    {
        $result = $this->service->store($this->ticket, null, $this->user, [
            $this->realFile('a.pdf', self::PDF),
            $this->realFile('b.png', self::PNG),
        ]);
        $this->assertCount(2, Storage::disk('local')->allFiles());

        $this->service->discard($result);

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_discard_tolera_archivos_inexistentes(): void
    {
        $result = $this->service->store($this->ticket, null, $this->user, [$this->realFile('a.pdf', self::PDF)]);
        Storage::disk('local')->delete($result->first()->path);

        $this->service->discard($result);

        $this->addToAssertionCount(1);
    }

    // ---------- rules() ----------

    public function test_rules_aceptan_archivos_validos(): void
    {
        $validator = Validator::make(
            ['files' => [$this->realFile('a.pdf', self::PDF), $this->realFile('b.png', self::PNG)]],
            TicketAttachmentService::rules()
        );

        $this->assertTrue($validator->passes(), json_encode($validator->errors()->all()));
    }

    public function test_rules_rechazan_invalidos(): void
    {
        foreach ([
            $this->realFile('a.php', '<?php'),
            $this->realFile('a.php.jpg', self::JPEG),
            $this->realFile('a.jpg', '<?php echo 1;'),
            $this->realFile('a.docx', random_bytes(64)),
            $this->realFile('a.pdf', ''),
        ] as $file) {
            $validator = Validator::make(['files' => [$file]], TicketAttachmentService::rules());
            $this->assertTrue($validator->fails(), $file->getClientOriginalName());
        }
    }

    public function test_rules_respetan_limites_y_atributo_personalizado(): void
    {
        $this->setLimit('attachments_max_files', 2);
        $this->setLimit('attachments_max_kb', 1);

        $tres = Validator::make(
            ['adjuntos' => [
                $this->realFile('a.pdf', self::PDF), $this->realFile('b.pdf', self::PDF), $this->realFile('c.pdf', self::PDF),
            ]],
            TicketAttachmentService::rules('adjuntos')
        );
        $this->assertTrue($tres->fails());
        $this->assertTrue($tres->errors()->has('adjuntos'));

        $grande = Validator::make(
            ['adjuntos' => [$this->realFile('a.pdf', self::PDF.str_repeat('a', 2048))]],
            TicketAttachmentService::rules('adjuntos')
        );
        $this->assertTrue($grande->errors()->has('adjuntos.0') || $grande->fails());
    }

    // ---------- Límites configurables ----------

    public function test_usa_los_limites_configurados(): void
    {
        $this->setLimit('attachments_max_files', 1);

        try {
            $this->service->store($this->ticket, null, $this->user, [
                $this->realFile('a.pdf', self::PDF), $this->realFile('b.pdf', self::PDF),
            ]);
            $this->fail('Debió lanzar DomainException.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('hasta 1 archivos', $e->getMessage());
        }

        $this->setLimit('attachments_max_files', 2);
        $this->assertCount(2, $this->service->store($this->ticket, null, $this->user, [
            $this->realFile('a.pdf', self::PDF), $this->realFile('b.pdf', self::PDF),
        ]));
    }

    private function setLimit(string $key, int $value): void
    {
        Setting::set($key, $value);
    }

    private function newMessage(Ticket $ticket): Message
    {
        return Message::create(['ticket_id' => $ticket->id, 'author_id' => $this->user->id, 'body' => 'Hola']);
    }
}
