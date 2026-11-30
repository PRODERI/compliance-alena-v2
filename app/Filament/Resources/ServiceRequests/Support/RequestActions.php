<?php

namespace App\Filament\Resources\ServiceRequests\Support;

use App\Enums\Catalog;
use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;
use App\Http\Controllers\ConceptController;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentStorage;
use App\Services\ServiceRequests\ServiceRequestTimeline;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

/** Acciones de consulta que comparten Mis solicitudes y las bandejas del operador (v1: modales info e informes). */
class RequestActions
{
    public static function info(): ViewAction
    {
        return ViewAction::make('info')->label('Información')->icon(Heroicon::OutlinedInformationCircle)
            ->modalHeading(fn (ServiceRequest $record) => "Solicitud {$record->code}")
            ->modalWidth(Width::SixExtraLarge)
            ->schema([])
            ->modalContent(fn (ServiceRequest $record) => view('filament.service-requests.info', [
                'request' => $record->loadMissing('members'),
                'tone' => self::tone($record->status->getColor()),
                'documentType' => CatalogItem::labelFor(Catalog::DocumentTypes, $record->type_document),
                'personType' => CatalogItem::labelFor(Catalog::PersonTypes, $record->person_type),
                'documents' => self::documentItems($record, client: true),
                'showInternalNotes' => Gate::allows('readInternalNotes', $record),
            ]));
    }

    /** Seguimiento: en qué paso va la solicitud y todo lo que le ha pasado, en orden. */
    /** Con $history (Historial de solicitudes) se ven también los eventos de gestión, como los recordatorios. */
    public static function tracking(bool $history = false): Action
    {
        return Action::make('tracking')->label(__('ui.tracking.action'))->icon(Heroicon::OutlinedMapPin)->color('info')
            ->modalHeading(fn (ServiceRequest $record) => __('ui.tracking.heading', ['code' => $record->code, 'name' => $record->name_of_the_evaluated]))
            ->modalSubmitAction(false)->modalCancelActionLabel(__('ui.reports_modal.close'))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalContent(fn (ServiceRequest $record) => view('filament.service-requests.tracking', [
                'request' => $record,
                'events' => app(ServiceRequestTimeline::class)->for($record, self::viewer(), withHistoryOnly: $history),
            ]));
    }

    private static function viewer(): User
    {
        /** @var User */
        return auth()->user();
    }

    public static function reports(): Action
    {
        return Action::make('reports')->label('Informes')->icon(Heroicon::OutlinedDocumentCheck)->color('success')
            ->visible(fn (ServiceRequest $record) => $record->status === ServiceRequestStatus::Done
                || $record->documents()->whereIn('kind', self::reportKinds())->exists())
            ->modalHeading(fn (ServiceRequest $record) => "Informes de la solicitud {$record->code}")
            ->modalSubmitAction(false)->modalCancelActionLabel(__('ui.reports_modal.close'))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalContent(fn (ServiceRequest $record) => view('filament.service-requests.reports', [
                'request' => $record,
                'result' => CatalogItem::labelFor(Catalog::Results, $record->result),
                'tone' => self::tone(CatalogItem::colorFor(Catalog::Results, $record->result)),
                'documents' => self::documentItems($record, client: false),
            ]));
    }

    /** Color del semáforo para el color del resultado en el catálogo; sin color conocido, neutro. */
    private static function tone(string $color): string
    {
        return match ($color) {
            'success' => 'green',
            'warning' => 'yellow',
            'danger' => 'red',
            default => 'neutral',
        };
    }

    /** @return list<string> */
    private static function reportKinds(): array
    {
        return [ServiceRequestDocumentKind::ResultReport->value, ServiceRequestDocumentKind::Concept->value, ServiceRequestDocumentKind::CustomConcept->value];
    }

    /**
     * Documentos con enlace firmado: los que cargó el cliente o los informes (el concepto en PDF primero).
     *
     * @return list<array{label: string, url: string, open_url: string, kind: string, file?: string, uploaded?: string|null}>
     */
    public static function documentItems(ServiceRequest $record, bool $client): array
    {
        $storage = app(DocumentStorage::class);

        $documents = $record->documents()
            ->when($client, fn ($q) => $q->whereNotIn('kind', self::reportKinds()), fn ($q) => $q->whereIn('kind', self::reportKinds()))
            ->get()
            ->reject(fn ($document) => $document->kind === ServiceRequestDocumentKind::CustomConcept->value);

        $items = [];

        if (! $client && $record->status === ServiceRequestStatus::Done && filled($record->result)) {
            $items[] = [
                'label' => __('ui.reports_modal.concept_pdf'),
                'url' => ConceptController::signedUrl($record),
                'open_url' => ConceptController::signedUrl($record, inline: true),
                'kind' => 'concept_pdf',
            ];
        }

        foreach ($documents as $document) {
            $label = $document->systemKind()?->getLabel() ?? CatalogItem::labelFor(Catalog::DocumentKinds, $document->kind);
            $suffix = $document->position > 0 ? ' '.($document->position + 1) : '';
            $items[] = [
                'label' => $label.$suffix,
                'url' => $storage->signedUrl($document),
                'open_url' => $storage->signedUrl($document, inline: true),
                'kind' => $document->kind,
                'file' => $document->original_name ?: basename((string) $document->path),
                'uploaded' => $document->created_at?->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A'),
            ];
        }

        return $items;
    }
}
