<?php

namespace App\Filament\Resources\Operation\Support;

use App\Actions\ServiceRequests\AiResponses;
use App\Actions\ServiceRequests\CancelByOperator;
use App\Actions\ServiceRequests\CloseWithResult;
use App\Actions\ServiceRequests\IntensifyRequest;
use App\Actions\ServiceRequests\RejectRequest;
use App\Actions\ServiceRequests\ResetRequest;
use App\Actions\ServiceRequests\SaveInternalNotes;
use App\Actions\ServiceRequests\TakeRequest;
use App\Actions\ServiceRequests\UpdateReports;
use App\Enums\AiResponseStatus;
use App\Enums\Catalog;
use App\Enums\ServiceRequestStatus;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentStorage;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

/** Acciones del operador en las bandejas (v1: Livewire/Module/Operador/*). La lógica está en App\Actions. */
class OperatorActions
{
    public static function take(): Action
    {
        return Action::make('take')->label('Asignarme')->icon(Heroicon::OutlinedHandRaised)->color('success')->button()
            ->requiresConfirmation()->modalDescription('La solicitud pasará a En proceso a su nombre.')
            ->visible(fn (ServiceRequest $record) => Gate::allows('take', $record))
            ->action(function (ServiceRequest $record) {
                app(TakeRequest::class)->handle(self::actor(), $record);
                Notification::make()->success()->title('Solicitud asignada')->send();
            });
    }

    public static function reject(): Action
    {
        return Action::make('reject')->label('Rechazar')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
            ->visible(fn (ServiceRequest $record) => $record->status === ServiceRequestStatus::InProcess && Gate::allows('operate', $record))
            ->schema([Textarea::make('reason')->label('Motivo del rechazo')->required()->rows(4)
                ->helperText('El cliente lo recibe por correo y puede corregir la solicitud.')])
            ->action(function (ServiceRequest $record, array $data) {
                app(RejectRequest::class)->handle(self::actor(), $record, $data['reason']);
                Notification::make()->success()->title('Solicitud rechazada')->send();
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancelByOperator')->label('Cancelar')->icon(Heroicon::OutlinedXCircle)->color('danger')
            ->visible(fn (ServiceRequest $record) => $record->status->canTransitionTo(ServiceRequestStatus::Cancelled) && Gate::allows('operate', $record))
            ->schema([Textarea::make('reason')->label('Motivo de la cancelación')->required()->rows(4)])
            ->action(function (ServiceRequest $record, array $data) {
                app(CancelByOperator::class)->handle(self::actor(), $record, $data['reason']);
                Notification::make()->success()->title('Solicitud cancelada')->send();
            });
    }

    public static function reset(): Action
    {
        return Action::make('reset')->label('Devolver al inicio')->icon(Heroicon::OutlinedArrowUturnLeft)->color('warning')
            ->requiresConfirmation()->modalDescription('Vuelve a Pendiente, sin operador ni comentarios, y se avisa al cliente.')
            ->visible(fn (ServiceRequest $record) => $record->status !== ServiceRequestStatus::Pending && Gate::allows('operate', $record))
            ->action(function (ServiceRequest $record) {
                app(ResetRequest::class)->handle(self::actor(), $record);
                Notification::make()->success()->title('Solicitud devuelta al inicio')->send();
            });
    }

    public static function manage(): Action
    {
        $storage = app(DocumentStorage::class);

        return Action::make('manage')->label('Gestionar')->icon(Heroicon::OutlinedCog6Tooth)->color('primary')->button()
            ->modalHeading(fn (ServiceRequest $record) => "Gestionar {$record->code}")->modalWidth('4xl')
            ->visible(fn (ServiceRequest $record) => in_array($record->status, [ServiceRequestStatus::InProcess, ServiceRequestStatus::Intensified], true)
                && Gate::allows('operate', $record))
            ->schema(fn (ServiceRequest $record) => [
                Select::make('next')->label('Cambio de estado')->required()->live()->default(ServiceRequestStatus::Done->value)
                    ->options([
                        ServiceRequestStatus::Done->value => 'Realizado (emitir concepto)',
                        ServiceRequestStatus::Intensified->value => 'Intensificada (DDI)',
                        ServiceRequestStatus::Cancelled->value => 'Cancelada',
                    ]),
                Section::make('Concepto')->visible(fn (Get $get) => $get('next') === ServiceRequestStatus::Done->value)->schema([
                    Grid::make(2)->schema([
                        Select::make('result')->label('Concepto')->required()
                            ->options(fn () => array_intersect_key(CatalogItem::options(Catalog::Results), array_flip(CloseWithResult::selectableResults()))),
                        Toggle::make('is_pep')->label('¿Es PEP? (Persona Expuesta Políticamente)')->inline(false),
                        TextInput::make('num_consult')->label('No. de consulta')->maxLength(255),
                        Radio::make('delivery')->label('Informe como')->inline()->live()->default('files')
                            ->options(['files' => 'Archivos', 'url' => 'Enlace']),
                    ]),
                    FileUpload::make('report_files')->label('Informes')->multiple()
                        ->required(fn (Get $get) => $get('delivery') === 'files')
                        ->visible(fn (Get $get) => $get('delivery') === 'files')
                        ->disk($storage->disk())
                        ->directory($storage->directory((string) $record->user->company?->name, (string) $record->identification_number))
                        ->acceptedFileTypes(config('compliance.documents.accepted_types'))
                        ->maxSize((int) config('compliance.documents.max_size_kb')),
                    TextInput::make('report_url')->label('Enlace del informe')->url()
                        ->required(fn (Get $get) => $get('delivery') === 'url')
                        ->visible(fn (Get $get) => $get('delivery') === 'url'),
                    FileUpload::make('custom_concept')->label('Concepto elaborado por el oficial de cumplimiento (opcional)')
                        ->helperText('Si adjunta un PDF, el cliente recibe este concepto en lugar del que genera la plataforma.')
                        ->acceptedFileTypes(['application/pdf'])
                        ->disk($storage->disk())
                        ->directory($storage->directory((string) $record->user->company?->name, (string) $record->identification_number))
                        ->maxSize((int) config('compliance.documents.max_size_kb')),
                    Grid::make(3)->schema([
                        TextInput::make('contact_person_name')->label('Persona de contacto')->maxLength(255),
                        TextInput::make('contact_person_position')->label('Cargo del contacto')->maxLength(255),
                        TextInput::make('contact_person_email')->label('Correo del contacto')->email()->maxLength(255),
                    ]),
                    Textarea::make('observacion')->label('Observaciones (van en el concepto)')->rows(3),
                ]),
                Section::make('Intensificación')->visible(fn (Get $get) => $get('next') === ServiceRequestStatus::Intensified->value)->schema([
                    Textarea::make('intensified_reason')->label('Motivo del paso a Debida Diligencia Intensificada')->rows(3)
                        ->default($record->intensified_reason),
                    Textarea::make('ddi_requested_docs')->label('Documentos adicionales que se piden al cliente')->rows(3)
                        ->default($record->ddi_requested_docs),
                ]),
                Textarea::make('comment')->label('Comentario para el cliente')->rows(3)
                    ->required(fn (Get $get) => $get('next') === ServiceRequestStatus::Cancelled->value),
                Textarea::make('internal_notes')->label(__('ui.internal_notes.label'))->rows(3)->maxLength(10000)
                    ->helperText(__('ui.internal_notes.help'))
                    ->default($record->operador_comment),
            ])
            ->action(function (ServiceRequest $record, array $data) {
                $operator = self::actor();

                match ($data['next']) {
                    ServiceRequestStatus::Done->value => app(CloseWithResult::class)->handle($operator, $record, [
                        ...$data,
                        'report_files' => ($data['delivery'] ?? 'files') === 'files' ? array_values($data['report_files'] ?? []) : null,
                        'report_url' => ($data['delivery'] ?? null) === 'url' ? $data['report_url'] : null,
                        'is_pep' => (bool) ($data['is_pep'] ?? false),
                    ]),
                    ServiceRequestStatus::Intensified->value => app(IntensifyRequest::class)->handle($operator, $record, $data),
                    default => app(CancelByOperator::class)->handle($operator, $record, (string) $data['comment']),
                };

                app(SaveInternalNotes::class)->handle($operator, $record, $data['internal_notes'] ?? null);

                Notification::make()->success()->title('Cambio guardado')->send();
            });
    }

    public static function aiReview(): Action
    {
        return Action::make('aiReview')->label('Respuesta IA')->icon(Heroicon::OutlinedSparkles)->color('warning')->button()
            ->visible(fn (ServiceRequest $record) => $record->ai_response_status === AiResponseStatus::Pending && Gate::allows('operate', $record))
            ->modalHeading('Revisar la respuesta de la IA')->modalWidth('3xl')
            ->modalSubmitActionLabel('Aprobar y cerrar')
            ->fillForm(fn (ServiceRequest $record) => ['observacion' => AiResponses::defaultObservation($record)])
            ->schema([
                Section::make('Lo que respondió la IA')->columns(2)->schema([
                    TextEntry::make('ai_result')->label('Concepto propuesto')->badge()
                        ->state(fn (ServiceRequest $record) => CatalogItem::labelFor(Catalog::Results, AiResponses::resultFor((string) data_get($record->ai_response, 'concepto_final')))),
                    TextEntry::make('ai_vixor')->label('No. Vixor')->placeholder('—')
                        ->state(fn (ServiceRequest $record) => data_get($record->ai_response, 'no_vixor')),
                    TextEntry::make('ai_review')->label('¿Pide revisión humana?')
                        ->state(fn (ServiceRequest $record) => data_get($record->ai_response, 'requiere_revision_humana') ? 'Sí' : 'No'),
                    TextEntry::make('ai_files')->label('Archivos')
                        ->state(fn (ServiceRequest $record) => count((array) data_get($record->ai_response, 'archivos', []))),
                ]),
                Toggle::make('is_pep')->label('¿Es PEP? (Persona Expuesta Políticamente)'),
                Grid::make(3)->schema([
                    TextInput::make('contact_person_name')->label('Persona de contacto')->maxLength(255),
                    TextInput::make('contact_person_position')->label('Cargo del contacto')->maxLength(255),
                    TextInput::make('contact_person_email')->label('Correo del contacto')->email()->maxLength(255),
                ]),
                Textarea::make('observacion')->label('Observaciones (van en el concepto)')->rows(5),
            ])
            ->extraModalFooterActions([
                Action::make('rejectAi')->label('Rechazar la respuesta')->color('danger')->requiresConfirmation()
                    ->modalDescription('La solicitud no cambia; la respuesta queda rechazada.')
                    ->action(function (ServiceRequest $record) {
                        app(AiResponses::class)->reject($record);
                        Notification::make()->success()->title('Respuesta de IA rechazada')->send();
                    })->cancelParentActions(),
            ])
            ->action(function (ServiceRequest $record, array $data) {
                app(AiResponses::class)->approve(self::actor(), $record, [...$data, 'is_pep' => (bool) ($data['is_pep'] ?? false)]);
                Notification::make()->success()->title('Solicitud cerrada con la respuesta de la IA')->send();
            });
    }

    public static function updateReports(): Action
    {
        $storage = app(DocumentStorage::class);

        return Action::make('updateReports')->label('Corregir informes')->icon(Heroicon::OutlinedArrowUpTray)
            ->visible(fn (ServiceRequest $record) => $record->status === ServiceRequestStatus::Done && Gate::allows('operate', $record))
            ->fillForm(fn (ServiceRequest $record) => ['num_consult' => $record->num_consult, 'observacion' => $record->observacion])
            ->schema(fn (ServiceRequest $record) => [
                FileUpload::make('report_files')->label('Informes nuevos (reemplazan los actuales)')->multiple()
                    ->disk($storage->disk())
                    ->directory($storage->directory((string) $record->user->company?->name, (string) $record->identification_number))
                    ->acceptedFileTypes(config('compliance.documents.accepted_types'))
                    ->maxSize((int) config('compliance.documents.max_size_kb')),
                TextInput::make('num_consult')->label('No. de consulta')->maxLength(255),
                Textarea::make('observacion')->label('Observaciones')->rows(3),
            ])
            ->action(function (ServiceRequest $record, array $data) {
                app(UpdateReports::class)->handle(self::actor(), $record, [...$data, 'report_files' => array_values($data['report_files'] ?? [])]);
                Notification::make()->success()->title('Informes actualizados')->send();
            });
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
