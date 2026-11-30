<?php

namespace App\Services\ServiceRequests;

use App\Enums\Permission;
use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Línea de tiempo de una solicitud a partir del log "solicitudes" (portado de v1: ServiceRequestTimeline).
 * Para lo ocurrido antes de que existiera el historial, usa las fechas guardadas en la solicitud.
 * activitylog v5 guarda los cambios en attribute_changes; los archivos son eventos "documents".
 */
class ServiceRequestTimeline
{
    /** Eventos de uso interno: el agente de IA no se le menciona a quien no es del equipo de operación. */
    private const INTERNAL_KINDS = ['ai'];

    /** Eventos de gestión que solo se ven en Historial de solicitudes, no en el Seguimiento de cada solicitud. */
    private const HISTORY_ONLY_KINDS = ['reminder', 'notified'];

    /**
     * Con $viewer, si no tiene el permiso de operador quita los eventos internos y cambia el nombre de quien
     * actuó por "Equipo de análisis" cuando no es de su empresa. Sin $withHistoryOnly (el Seguimiento) se quitan
     * además los eventos que solo se muestran en Historial de solicitudes (p. ej. los recordatorios enviados al
     * cliente) y, para cualquiera que lo abra, el nombre de quien no es de la empresa del cliente: el operador no
     * se nombra en el Seguimiento. Historial de solicitudes sí muestra al equipo quién hizo qué.
     *
     * @return list<array{date: CarbonInterface, title: string, detail: ?string, user: ?string, kind: string, inferred: bool, approximate: bool, company_id: ?string}>
     */
    public function for(ServiceRequest $request, ?User $viewer = null, bool $withHistoryOnly = false): array
    {
        $activities = Activity::query()
            ->inLog(ServiceRequest::ACTIVITY_LOG)
            ->forSubject($request)
            ->with('causer')
            ->oldest('id')
            ->get();

        $events = $this->build($request, $activities);

        if (! $withHistoryOnly) {
            $events = array_values(array_filter($events, fn (array $event) => ! in_array($event['kind'], self::HISTORY_ONLY_KINDS, true)));
            $events = $this->withTeamName($events, $request->user?->company_id);
        }

        if ($viewer !== null && ! $viewer->hasAnyPermissionOf(Permission::OperatorService, Permission::ServiceAudit)) {
            $events = array_values(array_filter($events, fn (array $event) => ! in_array($event['kind'], self::INTERNAL_KINDS, true)));
            // Al cliente no se le muestran los nombres del equipo interno, solo los de su propia empresa.
            $events = $this->withTeamName($events, $viewer->company_id);
        }

        return $events;
    }

    /**
     * Cambia por "Equipo de análisis" el nombre de quien actuó si no es de la empresa dada.
     *
     * @param  list<array{date: CarbonInterface, title: string, detail: ?string, user: ?string, kind: string, inferred: bool, approximate: bool, company_id: ?string}>  $events
     * @return list<array{date: CarbonInterface, title: string, detail: ?string, user: ?string, kind: string, inferred: bool, approximate: bool, company_id: ?string}>
     */
    private function withTeamName(array $events, ?string $companyId): array
    {
        return array_map(fn (array $event) => $event['user'] !== null && $event['company_id'] !== $companyId
            ? [...$event, 'user' => __('ui.tracking.team')]
            : $event, $events);
    }

    /**
     * @param  Collection<int, Activity>  $activities
     * @return list<array{date: CarbonInterface, title: string, detail: ?string, user: ?string, kind: string, inferred: bool, approximate: bool, company_id: ?string}>
     */
    public function build(ServiceRequest $request, Collection $activities): array
    {
        return $activities->flatMap(fn (Activity $activity) => $this->fromActivity($activity))
            ->concat($this->fromColumns($request, $activities))
            ->sortBy(fn (array $event) => $event['date']->getTimestamp())
            ->values()->all();
    }

    /** @return list<array{date: CarbonInterface, title: string, detail: ?string, user: ?string, kind: string, inferred: bool, approximate: bool, company_id: ?string}> */
    private function fromActivity(Activity $activity): array
    {
        $new = (array) ($activity->attribute_changes['attributes'] ?? []);
        $old = (array) ($activity->attribute_changes['old'] ?? []);
        $user = $activity->causer instanceof User ? $activity->causer->fullName() : null;
        $companyId = $activity->causer instanceof User ? $activity->causer->company_id : null;
        $event = fn (string $kind, string $title, ?string $detail = null) => [
            'date' => $activity->created_at ?? now(),
            'title' => $title,
            'detail' => $detail,
            'user' => $user,
            'kind' => $kind,
            'inferred' => false,
            'approximate' => false,
            'company_id' => $companyId,
        ];

        if ($activity->event === 'created') {
            return [$event('created', 'Solicitud creada', $this->join([$new['type_service'] ?? null, isset($new['status']) ? 'Estado: '.$new['status'] : null]))];
        }

        if ($activity->event === 'corrected') {
            return [$event('client', 'El cliente corrigió la solicitud')];
        }

        if ($activity->event === 'operator_notified') {
            return [$event('notified', 'Se avisó por correo al operador que la solicitud fue corregida')];
        }

        // Rechazo o cancelación: un solo evento con su motivo (al rechazar, la solicitud queda a nombre de quien rechazó).
        $closing = ServiceRequestStatus::tryFrom((string) ($new['status'] ?? ''));
        if (in_array($closing, [ServiceRequestStatus::Rejected, ServiceRequestStatus::Cancelled, ServiceRequestStatus::CancelledByClient], true)) {
            $reason = trim(strip_tags((string) ($new['operador_to_customer_comment'] ?? '')));

            return [$event('closed', $closing === ServiceRequestStatus::Rejected ? 'Solicitud rechazada' : 'Solicitud cancelada', $reason !== '' ? 'Motivo: '.$reason : null)];
        }

        if ($activity->event === 'documents') {
            return [$event(...$this->documentEvent((string) $activity->getProperty('kind')))];
        }

        $events = [];

        if (array_key_exists('user_operador_id', $new)) {
            $events[] = $event('assigned', $new['user_operador_id'] ? 'Operador asignado' : 'Se quitó el operador');
        }
        if (! empty($new['intensified_at'])) {
            $events[] = $event('intensified', 'Pasó a Debida Diligencia Intensificada', $new['intensified_reason'] ?? null);
        }
        if (! empty($new['ddi_docs_uploaded_at'])) {
            $events[] = $event('client', 'El cliente cargó los documentos solicitados');
        }
        if (! empty($new['rejection_last_reminder_at'])) {
            $events[] = $event('reminder', 'Se le recordó al cliente corregir la solicitud rechazada');
        }
        if (! empty($new['ddi_last_reminder_at'])) {
            $events[] = $event('reminder', 'Se le recordó al cliente cargar los documentos pendientes');
        }
        if (array_key_exists('ai_response_status', $new) && $new['ai_response_status'] !== null) {
            $events[] = $event('ai', match ($new['ai_response_status']) {
                'Pendiente' => 'Llegó la respuesta de la IA',
                'Aprobada' => 'Respuesta de la IA aprobada',
                'Rechazada' => 'Respuesta de la IA rechazada',
                default => 'Respuesta de la IA: '.$new['ai_response_status'],
            });
        }
        if (array_key_exists('status', $new) && ! ($new['status'] === ServiceRequestStatus::Intensified->value && ! empty($new['intensified_at']))) {
            $events[] = $event('status', 'Cambió de estado', $this->change($old['status'] ?? null, $new['status']));
        }
        if (array_key_exists('result', $new) && $new['result'] !== null && array_key_exists('result', $old)) {
            $events[] = $event('result', 'Resultado registrado', $this->change($old['result'] ?? null, $new['result']));
        }

        return $events;
    }

    /** @return array{0: string, 1: string} */
    private function documentEvent(string $kind): array
    {
        return match (ServiceRequestDocumentKind::tryFrom($kind)) {
            ServiceRequestDocumentKind::CustomConcept => ['concept', 'Se cargó el concepto del oficial de cumplimiento'],
            ServiceRequestDocumentKind::ResultReport, ServiceRequestDocumentKind::Concept => ['concept', 'Se emitió el concepto'],
            ServiceRequestDocumentKind::DdiAdditional => ['client', 'El cliente cargó los documentos solicitados'],
            default => ['documents', 'Se cargaron documentos'],
        };
    }

    /**
     * Fechas guardadas en la solicitud que no tienen registro en el historial (solicitudes anteriores).
     *
     * @param  Collection<int, Activity>  $activities
     * @return list<array{date: CarbonInterface, title: string, detail: ?string, user: ?string, kind: string, inferred: bool, approximate: bool, company_id: ?string}>
     */
    private function fromColumns(ServiceRequest $request, Collection $activities): array
    {
        $logged = $activities->flatMap(fn (Activity $a) => array_keys((array) ($a->attribute_changes['attributes'] ?? [])))->unique();
        $hasCreated = $activities->contains(fn (Activity $a) => $a->event === 'created');
        $hasDocuments = $activities->contains(fn (Activity $a) => $a->event === 'documents');

        $columns = [
            'created_at' => ['created', 'Solicitud creada', $hasCreated],
            'intensified_at' => ['intensified', 'Pasó a Debida Diligencia Intensificada', $logged->contains('intensified_at')],
            'ddi_docs_uploaded_at' => ['client', 'El cliente cargó los documentos solicitados', $logged->contains('ddi_docs_uploaded_at')],
            'date_end_service' => ['concept', 'Se emitió el concepto', $logged->contains('date_end_service') || $hasDocuments],
        ];

        $events = [];
        foreach ($columns as $column => [$kind, $title, $alreadyLogged]) {
            if ($alreadyLogged || empty($request->{$column})) {
                continue;
            }
            $events[] = [
                'date' => Carbon::parse($request->{$column}),
                'title' => $title,
                'detail' => $column === 'intensified_at' ? $request->intensified_reason : null,
                'user' => null,
                'kind' => $kind,
                'inferred' => true,
                'approximate' => false,
                'company_id' => null,
            ];
        }

        // Rechazo y cancelación no guardan fecha propia: se aproxima con la última modificación (como v1).
        $closed = [ServiceRequestStatus::Rejected, ServiceRequestStatus::Cancelled, ServiceRequestStatus::CancelledByClient];
        if (in_array($request->status, $closed, true) && ! $logged->contains('status') && $request->updated_at) {
            $comment = trim(strip_tags((string) $request->operador_to_customer_comment));
            $events[] = [
                'date' => Carbon::parse($request->updated_at),
                'title' => $request->status === ServiceRequestStatus::Rejected ? 'Solicitud rechazada' : 'Solicitud cancelada',
                'detail' => $comment !== '' ? 'Motivo: '.$comment : null,
                'user' => null,
                'kind' => 'closed',
                'inferred' => true,
                'approximate' => true,
                'company_id' => null,
            ];
        }

        return $events;
    }

    private function change(?string $old, ?string $new): string
    {
        return $old ? "{$old} → {$new}" : (string) $new;
    }

    /** @param  list<string|null>  $parts */
    private function join(array $parts): ?string
    {
        return implode(' · ', array_filter($parts)) ?: null;
    }
}
