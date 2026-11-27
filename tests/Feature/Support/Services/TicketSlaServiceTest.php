<?php

namespace Tests\Feature\Support\Services;

use App\Enums\Support\TicketPriority;
use App\Enums\Support\TicketStatus;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Services\Support\TicketSlaService;
use Carbon\Carbon;
use Tests\Support\SupportTestCase;

class TicketSlaServiceTest extends SupportTestCase
{
    private const TZ = 'America/Bogota';

    private TicketSlaService $sla;

    private string $previousTz;

    protected function setUp(): void
    {
        parent::setUp();

        // Como en producción: la zona de la app es también la de PHP (así se leen las fechas de la base).
        $this->previousTz = date_default_timezone_get();
        config(['app.timezone' => self::TZ]);
        date_default_timezone_set(self::TZ);
        $this->sla = new TicketSlaService;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set($this->previousTz);
        parent::tearDown();
    }

    private function at(string $date): Carbon
    {
        return Carbon::parse($date, self::TZ);
    }

    private function assertDate(string $expected, Carbon $actual): void
    {
        $this->assertSame($expected, $actual->copy()->setTimezone(self::TZ)->format('Y-m-d H:i'));
    }

    /** @param  array<mixed>  $state */
    private function ticket(array $state = []): Ticket
    {
        $ticket = new Ticket([
            'requester_id' => $this->makeUser()->id, 'category_id' => $this->category->id,
            'subject' => 'Asunto', 'description' => 'Descripción suficientemente larga',
        ]);
        $ticket->save();
        $ticket->forceFill($state)->save();

        return $ticket->fresh();
    }

    // ---------- addBusinessHours ----------
    // 2026-11-02 es lunes; 2026-11-06 viernes; 2026-11-07 sábado.

    public function test_dentro_de_horario(): void
    {
        $this->assertDate('2026-11-05 13:00', $this->sla->addBusinessHours($this->at('2026-11-05 10:00'), 3));
    }

    public function test_antes_de_abrir_arranca_en_la_apertura(): void
    {
        $this->assertDate('2026-11-05 10:00', $this->sla->addBusinessHours($this->at('2026-11-05 07:00'), 2));
    }

    public function test_despues_de_cerrar_pasa_al_dia_siguiente(): void
    {
        $this->assertDate('2026-11-06 09:00', $this->sla->addBusinessHours($this->at('2026-11-05 19:00'), 1));
        $this->assertDate('2026-11-06 09:00', $this->sla->addBusinessHours($this->at('2026-11-05 18:00'), 1));
    }

    public function test_viernes_tarde_continua_el_lunes(): void
    {
        $this->assertDate('2026-11-09 10:00', $this->sla->addBusinessHours($this->at('2026-11-06 16:00'), 4));
    }

    public function test_sabado_y_domingo_arrancan_el_lunes(): void
    {
        $this->assertDate('2026-11-09 09:00', $this->sla->addBusinessHours($this->at('2026-11-07 10:00'), 1));
        $this->assertDate('2026-11-09 09:00', $this->sla->addBusinessHours($this->at('2026-11-08 23:00'), 1));
    }

    public function test_cruza_varios_dias(): void
    {
        $this->assertDate('2026-11-05 10:00', $this->sla->addBusinessHours($this->at('2026-11-02 15:00'), 25));
    }

    public function test_horas_fraccionarias(): void
    {
        $this->assertDate('2026-11-02 10:15', $this->sla->addBusinessHours($this->at('2026-11-02 09:45'), 0.5));
        $this->assertDate('2026-11-02 18:00', $this->sla->addBusinessHours($this->at('2026-11-02 17:45'), 0.25));
        $this->assertDate('2026-11-03 08:15', $this->sla->addBusinessHours($this->at('2026-11-02 17:45'), 0.5));
    }

    public function test_ciento_veinte_horas(): void
    {
        $this->assertDate('2026-11-17 18:00', $this->sla->addBusinessHours($this->at('2026-11-02 08:00'), 120));
    }

    public function test_cero_horas_devuelve_el_inicio_efectivo(): void
    {
        $this->assertDate('2026-11-05 10:00', $this->sla->addBusinessHours($this->at('2026-11-05 10:00'), 0));
        $this->assertDate('2026-11-09 08:00', $this->sla->addBusinessHours($this->at('2026-11-07 10:00'), 0));
        $this->assertDate('2026-11-05 08:00', $this->sla->addBusinessHours($this->at('2026-11-05 06:00'), 0));
    }

    public function test_no_muta_el_argumento(): void
    {
        $from = $this->at('2026-11-07 10:00');
        $this->sla->addBusinessHours($from, 5);

        $this->assertDate('2026-11-07 10:00', $from);
    }

    public function test_respeta_la_zona_horaria_de_la_aplicacion(): void
    {
        // 15:00 UTC = 10:00 en Bogotá
        $result = $this->sla->addBusinessHours(Carbon::parse('2026-11-05 15:00', 'UTC'), 2);

        $this->assertDate('2026-11-05 12:00', $result);
    }

    public function test_dias_y_horario_personalizados(): void
    {
        Setting::set('business_days', '1,3');
        Setting::set('business_hours_start', '09:00');
        Setting::set('business_hours_end', '12:00');

        // Martes no es hábil: arranca el miércoles a las 09:00
        $this->assertDate('2026-11-04 10:00', $this->sla->addBusinessHours($this->at('2026-11-03 10:00'), 1));
        // 2 h el lunes y 2 h el miércoles
        $this->assertDate('2026-11-04 11:00', $this->sla->addBusinessHours($this->at('2026-11-02 10:00'), 4));
    }

    public function test_configuracion_invalida_usa_los_valores_por_defecto(): void
    {
        Setting::set('business_days', 'abc,0,8');
        Setting::set('business_hours_start', '20:00');
        Setting::set('business_hours_end', '08:00');

        $this->assertDate('2026-11-05 11:00', $this->sla->addBusinessHours($this->at('2026-11-05 10:00'), 1));
        $this->assertDate('2026-11-09 09:00', $this->sla->addBusinessHours($this->at('2026-11-07 10:00'), 1));
    }

    public function test_horario_vacio_o_igual_usa_los_valores_por_defecto(): void
    {
        Setting::set('business_days', '');
        Setting::set('business_hours_start', '10:00');
        Setting::set('business_hours_end', '10:00');

        $this->assertDate('2026-11-05 09:00', $this->sla->addBusinessHours($this->at('2026-11-05 08:00'), 1));
    }

    public function test_formato_de_hora_invalido_usa_los_valores_por_defecto(): void
    {
        Setting::set('business_hours_start', '8am');

        $this->assertDate('2026-11-05 09:00', $this->sla->addBusinessHours($this->at('2026-11-05 08:00'), 1));
    }

    // ---------- Plazos ----------

    public function test_primera_respuesta_usa_las_horas_de_la_categoria(): void
    {
        // La categoría base tiene 4 h
        $this->assertDate('2026-11-05 14:00', $this->sla->firstResponseDue($this->category, $this->at('2026-11-05 10:00')));
    }

    public function test_resolucion_usa_los_ajustes_por_prioridad(): void
    {
        $from = $this->at('2026-11-05 10:00');

        $this->assertDate('2026-11-05 14:00', $this->sla->resolutionDue(TicketPriority::Urgent, $from));
        // 24 h hábiles = 2 jornadas y 4 h: jueves 10:00 -> 8 h jueves, 10 h viernes, 6 h lunes
        $this->assertDate('2026-11-09 14:00', $this->sla->resolutionDue(TicketPriority::High, $from));
    }

    public function test_resolucion_respeta_el_ajuste_modificado(): void
    {
        Setting::set('sla_resolution_hours_low', 2);

        $this->assertDate('2026-11-05 12:00', $this->sla->resolutionDue(TicketPriority::Low, $this->at('2026-11-05 10:00')));
    }

    // ---------- businessMinutesBetween ----------

    public function test_minutos_habiles_mismo_dia(): void
    {
        $this->assertSame(150, $this->sla->businessMinutesBetween($this->at('2026-11-02 09:00'), $this->at('2026-11-02 11:30')));
    }

    public function test_minutos_habiles_cruzando_la_noche(): void
    {
        $this->assertSame(120, $this->sla->businessMinutesBetween($this->at('2026-11-05 17:00'), $this->at('2026-11-06 09:00')));
    }

    public function test_minutos_habiles_cruzando_fin_de_semana(): void
    {
        $this->assertSame(120, $this->sla->businessMinutesBetween($this->at('2026-11-06 17:00'), $this->at('2026-11-09 09:00')));
    }

    public function test_minutos_habiles_fuera_de_horario_son_cero(): void
    {
        $this->assertSame(0, $this->sla->businessMinutesBetween($this->at('2026-11-07 09:00'), $this->at('2026-11-08 18:00')));
        $this->assertSame(0, $this->sla->businessMinutesBetween($this->at('2026-11-05 19:00'), $this->at('2026-11-06 07:00')));
    }

    public function test_minutos_habiles_rango_invertido_o_vacio(): void
    {
        $this->assertSame(0, $this->sla->businessMinutesBetween($this->at('2026-11-02 11:00'), $this->at('2026-11-02 09:00')));
        $this->assertSame(0, $this->sla->businessMinutesBetween($this->at('2026-11-02 09:00'), $this->at('2026-11-02 09:00')));
    }

    public function test_minutos_habiles_de_una_semana_completa(): void
    {
        $this->assertSame(5 * 600, $this->sla->businessMinutesBetween($this->at('2026-11-02 00:00'), $this->at('2026-11-09 00:00')));
    }

    // ---------- isBreached ----------

    public function test_ticket_sin_fechas_limite_no_esta_vencido(): void
    {
        $this->assertFalse($this->sla->isBreached($this->ticket(), $this->at('2030-01-01 10:00')));
    }

    public function test_primera_respuesta_vencida(): void
    {
        $ticket = $this->ticket(['first_response_due_at' => $this->at('2026-11-05 12:00')]);

        $this->assertTrue($this->sla->isBreached($ticket, $this->at('2026-11-05 12:01')));
        $this->assertFalse($this->sla->isBreached($ticket, $this->at('2026-11-05 11:59')));
    }

    public function test_primera_respuesta_cumplida_no_vence(): void
    {
        $ticket = $this->ticket([
            'first_response_due_at' => $this->at('2026-11-05 12:00'),
            'first_response_at' => $this->at('2026-11-05 11:00'),
        ]);

        $this->assertFalse($this->sla->isBreached($ticket, $this->at('2026-11-10 12:00')));
    }

    public function test_resolucion_de_ticket_abierto_compara_con_ahora(): void
    {
        $ticket = $this->ticket([
            'first_response_at' => $this->at('2026-11-05 09:00'),
            'resolution_due_at' => $this->at('2026-11-06 10:00'),
        ]);

        $this->assertFalse($this->sla->isBreached($ticket, $this->at('2026-11-06 09:00')));
        $this->assertTrue($this->sla->isBreached($ticket, $this->at('2026-11-06 10:01')));
    }

    public function test_resolucion_de_ticket_resuelto_compara_con_resolved_at(): void
    {
        $base = [
            'status' => TicketStatus::Resolved->value,
            'first_response_at' => $this->at('2026-11-05 09:00'),
            'resolution_due_at' => $this->at('2026-11-06 10:00'),
        ];
        $now = $this->at('2026-12-01 10:00');

        $enTiempo = $this->ticket($base + ['resolved_at' => $this->at('2026-11-06 09:00')]);
        $tarde = $this->ticket(array_merge($base, ['resolved_at' => $this->at('2026-11-06 11:00')]));

        $this->assertFalse($this->sla->isBreached($enTiempo, $now));
        $this->assertTrue($this->sla->isBreached($tarde, $now));
    }

    public function test_resolucion_de_ticket_cerrado_usa_closed_at_si_no_hay_resolved_at(): void
    {
        $base = [
            'status' => TicketStatus::Closed->value,
            'first_response_at' => $this->at('2026-11-05 09:00'),
            'resolution_due_at' => $this->at('2026-11-06 10:00'),
        ];
        $now = $this->at('2026-12-01 10:00');

        $this->assertFalse($this->sla->isBreached($this->ticket($base + ['closed_at' => $this->at('2026-11-06 09:00')]), $now));
        $this->assertTrue($this->sla->isBreached($this->ticket(array_merge($base, ['closed_at' => $this->at('2026-11-06 12:00')])), $now));
    }

    public function test_sin_now_usa_la_hora_actual(): void
    {
        Carbon::setTestNow($this->at('2026-11-06 12:00'));
        $ticket = $this->ticket(['first_response_due_at' => $this->at('2026-11-06 11:00')]);

        $this->assertTrue($this->sla->isBreached($ticket));
    }
}
