<?php

namespace App\Filament\Resources\ServiceRequests\Support;

use App\Enums\Catalog;
use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;
use App\Http\Controllers\ConceptController;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Services\DocumentStorage;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/** Acciones de consulta que comparten Mis solicitudes y las bandejas del operador (v1: modales info e informes). */
class RequestActions
{
    public static function info(): ViewAction
    {
        return ViewAction::make('info')->label('Información')->icon(Heroicon::OutlinedInformationCircle)
            ->modalHeading(fn (ServiceRequest $record) => "Solicitud {$record->code}")
            ->schema([
                Section::make('Evaluado')->columns(3)->schema([
                    TextEntry::make('name_of_the_evaluated')->label('Nombre o razón social'),
                    TextEntry::make('type_document')->label('Tipo de documento')
                        ->formatStateUsing(fn (?string $state) => CatalogItem::labelFor(Catalog::DocumentTypes, $state)),
                    TextEntry::make('identification_number')->label('Identificación'),
                    TextEntry::make('person_type')->label('Tipo de persona')
                        ->formatStateUsing(fn (?string $state) => CatalogItem::labelFor(Catalog::PersonTypes, $state)),
                    TextEntry::make('counterparty')->label('Contraparte')
                        ->formatStateUsing(fn (ServiceRequest $record) => trim($record->counterparty.' '.($record->counterparty_detail ? "({$record->counterparty_detail})" : ''))),
                    TextEntry::make('workstation')->label('Cargo')->placeholder('—'),
                    TextEntry::make('city')->label('Ciudad')->placeholder('—'),
                    TextEntry::make('phone_1')->label('Teléfono')->placeholder('—'),
                    TextEntry::make('address')->label('Dirección')->placeholder('—'),
                ]),
                Section::make('Solicitud')->columns(3)->schema([
                    TextEntry::make('type_service')->label('Servicio'),
                    TextEntry::make('status')->label('Estado')->badge(),
                    TextEntry::make('created_at')->label('Solicitada')->dateTime('d/m/Y h:i A'),
                    TextEntry::make('customer_comment')->label('Comentario del cliente')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('operador_to_customer_comment')->label('Observaciones del operador')->placeholder('—')->columnSpanFull()->html(),
                    TextEntry::make('ddi_requested_docs')->label('Documentos adicionales pedidos (DDI)')->placeholder('—')->columnSpanFull()
                        ->visible(fn (ServiceRequest $record) => filled($record->ddi_requested_docs)),
                ]),
                Section::make('Miembros adicionales')->visible(fn (ServiceRequest $record) => $record->members()->exists())->schema([
                    RepeatableEntry::make('members')->hiddenLabel()->columns(4)->schema([
                        TextEntry::make('name')->label('Nombre'),
                        TextEntry::make('type_document')->label('Documento'),
                        TextEntry::make('identification_number')->label('Identificación'),
                        TextEntry::make('role')->label('Rol')->formatStateUsing(fn (?string $state) => CatalogItem::labelFor(Catalog::MemberRoles, $state)),
                    ]),
                ]),
                Section::make('Documentos cargados')->schema([
                    TextEntry::make('uploaded_documents')->hiddenLabel()->html()
                        ->state(fn (ServiceRequest $record) => self::documentLinks($record, client: true)),
                ]),
            ]);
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

    /** Lista HTML de enlaces firmados: los documentos del cliente o los informes. */
    public static function documentLinks(ServiceRequest $record, bool $client): string
    {
        $items = self::documentItems($record, $client);

        if ($items === []) {
            return '—';
        }

        return collect($items)
            ->map(fn (array $item) => '<a class="text-primary-600 underline" target="_blank" href="'.e($item['url']).'">'.e($item['label']).'</a>')
            ->implode('<br>');
    }

    /**
     * Documentos con enlace firmado: los que cargó el cliente o los informes (el concepto en PDF primero).
     *
     * @return list<array{label: string, url: string, kind: string}>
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
            $items[] = ['label' => __('ui.reports_modal.concept_pdf'), 'url' => ConceptController::signedUrl($record), 'kind' => 'concept_pdf'];
        }

        foreach ($documents as $document) {
            $label = $document->systemKind()?->getLabel() ?? CatalogItem::labelFor(Catalog::DocumentKinds, $document->kind);
            $suffix = $document->position > 0 ? ' '.($document->position + 1) : '';
            $items[] = ['label' => $label.$suffix, 'url' => $storage->signedUrl($document), 'kind' => $document->kind];
        }

        return $items;
    }
}
