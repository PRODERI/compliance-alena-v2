<?php

namespace App\Services\Support;

use App\Enums\Support\TicketPriority;
use App\Models\Support\Category;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use Carbon\Carbon;

/**
 * Cálculo de plazos de SLA en horas hábiles (días y horario configurables en los ajustes del módulo).
 * Todo se calcula en la zona horaria de la aplicación y los resultados se devuelven en ella.
 */
class TicketSlaService
{
    /** Suma horas hábiles (admite fracciones) a partir de `$from`; si cae fuera de horario arranca en la siguiente apertura. */
    public function addBusinessHours(Carbon $from, int|float $hours): Carbon
    {
        [$days, $open, $close] = $this->schedule();

        $cursor = $this->nextWorkingMoment($from->copy()->setTimezone(config('app.timezone')), $days, $open, $close);
        $remaining = max(0, (int) round($hours * 60));

        // Cada vuelta consume una jornada completa (o termina), así que el tope es holgado y finito.
        $maxDays = intdiv($remaining, $close - $open) + 2;

        for ($i = 0; $i < $maxDays && $remaining > 0; $i++) {
            $dayEnd = $cursor->copy()->startOfDay()->addMinutes($close);
            $available = (int) floor($cursor->diffInSeconds($dayEnd, false) / 60);

            if ($remaining <= $available) {
                return $cursor->addMinutes($remaining);
            }

            $remaining -= $available;
            $cursor = $this->nextWorkingMoment($dayEnd, $days, $open, $close);
        }

        return $cursor;
    }

    public function firstResponseDue(Category $category, Carbon $from): Carbon
    {
        return $this->addBusinessHours($from, (float) $category->first_response_hours);
    }

    public function resolutionDue(TicketPriority $priority, Carbon $from): Carbon
    {
        return $this->addBusinessHours($from, (float) Setting::get('sla_resolution_hours_'.$priority->value));
    }

    /** Minutos hábiles transcurridos entre dos instantes (0 si `$to <= $from`). */
    public function businessMinutesBetween(Carbon $from, Carbon $to): int
    {
        if ($to->lessThanOrEqualTo($from)) {
            return 0;
        }

        [$days, $open, $close] = $this->schedule();
        $tz = config('app.timezone');
        $from = $from->copy()->setTimezone($tz);
        $to = $to->copy()->setTimezone($tz);

        $seconds = 0;
        for ($day = $from->copy()->startOfDay(); $day->lessThanOrEqualTo($to); $day->addDay()->startOfDay()) {
            if (! in_array($day->dayOfWeekIso, $days, true)) {
                continue;
            }

            $start = max($day->copy()->addMinutes($open)->getTimestamp(), $from->getTimestamp());
            $end = min($day->copy()->addMinutes($close)->getTimestamp(), $to->getTimestamp());
            $seconds += max(0, $end - $start);
        }

        return intdiv($seconds, 60);
    }

    /**
     * Vencido si no hay primera respuesta y su plazo ya pasó, o si la resolución
     * (fecha de resolución/cierre en tickets terminados, `$now` en abiertos) superó su plazo.
     */
    public function isBreached(Ticket $ticket, ?Carbon $now = null): bool
    {
        $now ??= Carbon::now();

        if ($ticket->first_response_due_at && ! $ticket->first_response_at && $now->greaterThan($ticket->first_response_due_at)) {
            return true;
        }

        if (! $ticket->resolution_due_at) {
            return false;
        }

        $finished = $ticket->isResolved() || $ticket->isClosed();
        $reference = $finished ? ($ticket->resolved_at ?? $ticket->closed_at ?? $now) : $now;

        return $reference->greaterThan($ticket->resolution_due_at);
    }

    /**
     * Primer instante laborable igual o posterior a `$t`.
     *
     * @param  int[]  $days
     */
    private function nextWorkingMoment(Carbon $t, array $days, int $open, int $close): Carbon
    {
        $t = $t->copy();

        for ($i = 0; $i <= 8; $i++) {
            if (in_array($t->dayOfWeekIso, $days, true)) {
                $dayStart = $t->copy()->startOfDay();
                if ($t->lessThan($dayStart->copy()->addMinutes($open))) {
                    return $dayStart->addMinutes($open);
                }
                if ($t->lessThan($dayStart->copy()->addMinutes($close))) {
                    return $t;
                }
            }
            $t = $t->copy()->addDay()->startOfDay();
        }

        return $t; // inalcanzable: `schedule()` garantiza al menos un día hábil
    }

    /**
     * Días hábiles (ISO) y minutos de apertura/cierre del día; valores inválidos caen a los por defecto.
     *
     * @return array{0: int[], 1: int, 2: int}
     */
    private function schedule(): array
    {
        $defaults = Setting::DEFAULTS;

        $days = collect(explode(',', (string) Setting::get('business_days')))
            ->map(fn ($d) => trim($d))
            ->filter(fn ($d) => preg_match('/^[1-7]$/', $d))
            ->map(fn ($d) => (int) $d)->unique()->values()->all();

        if ($days === []) {
            $days = array_map('intval', explode(',', $defaults['business_days']));
        }

        $open = $this->toMinutes(Setting::get('business_hours_start'));
        $close = $this->toMinutes(Setting::get('business_hours_end'));

        if ($open === null || $close === null || $open >= $close) {
            $open = $this->toMinutes($defaults['business_hours_start']);
            $close = $this->toMinutes($defaults['business_hours_end']);
        }

        return [$days, $open, $close];
    }

    private function toMinutes(mixed $time): ?int
    {
        if (! is_string($time) || ! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($time), $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }
}
