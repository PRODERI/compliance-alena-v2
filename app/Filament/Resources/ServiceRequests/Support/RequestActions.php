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
            ->modalSubmitAction(false)->modalCancelActionLabel('Cerrar')
            ->schema([
                TextEntry::make('result')->label('Resultado')->badge()
                    ->formatStateUsing(fn (?string $state) => CatalogItem::labelFor(Catalog::Results, $state))
                    ->color(fn (?string $state) => CatalogItem::colorFor(Catalog::Results, $state)),
                TextEntry::make('is_pep')->label('¿Es PEP?')->formatStateUsing(fn (?bool $state) => match ($state) {
                    true => 'Sí', false => 'No', default => '—',
                }),
                TextEntry::make('reports')->label('Documentos')->html()
                    ->state(fn (ServiceRequest $record) => self::documentLinks($record, client: false)),
            ]);
    }

    /** @return list<string> */
    private static function reportKinds(): array
    {
        return [ServiceRequestDocumentKind::ResultReport->value, ServiceRequestDocumentKind::Concept->value, ServiceRequestDocumentKind::CustomConcept->value];
    }

    /** Lista HTML de enlaces firmados: los documentos del cliente o los informes. */
    public static function documentLinks(ServiceRequest $record, bool $client): string
    {
        $storage = app(DocumentStorage::class);

        $documents = $record->documents()
            ->when($client, fn ($q) => $q->whereNotIn('kind', self::reportKinds()), fn ($q) => $q->whereIn('kind', self::reportKinds()))
            ->get();

        $links = [];

        if (! $client && $record->status === ServiceRequestStatus::Done && filled($record->result)) {
            $links[] = '<a class="text-primary-600 underline" target="_blank" href="'.e(ConceptController::signedUrl($record)).'">Concepto de debida diligencia (PDF)</a>';
        }

        $documents = $documents->reject(fn ($document) => $document->kind === ServiceRequestDocumentKind::CustomConcept->value);

        if ($documents->isEmpty() && $links === []) {
            return '—';
        }

        return collect($links)->merge($documents->map(function ($document) use ($storage) {
            $label = $document->systemKind()?->getLabel() ?? CatalogItem::labelFor(Catalog::DocumentKinds, $document->kind);
            $suffix = $document->position > 0 ? ' '.($document->position + 1) : '';

            return '<a class="text-primary-600 underline" target="_blank" href="'.e($storage->signedUrl($document)).'">'.e($label.$suffix).'</a>';
        }))->implode('<br>');
    }
}
