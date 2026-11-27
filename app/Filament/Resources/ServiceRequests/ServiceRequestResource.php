<?php

namespace App\Filament\Resources\ServiceRequests;

use App\Actions\ServiceRequests\CancelByClient;
use App\Actions\ServiceRequests\UploadDdiDocuments;
use App\Enums\Catalog;
use App\Enums\Permission;
use App\Enums\RequestValidity;
use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\ServiceRequests\Pages\CreateServiceRequest;
use App\Filament\Resources\ServiceRequests\Pages\EditServiceRequest;
use App\Filament\Resources\ServiceRequests\Pages\ListServiceRequests;
use App\Filament\Resources\ServiceRequests\Schemas\ServiceRequestForm;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * "Mis solicitudes": el lado del cliente (v1: ListServiceRequestLivewire). Cada quien ve lo que su alcance
 * le permite (ServiceRequest::visibleTo). La operación (bandejas del operador) es el P5.
 */
class ServiceRequestResource extends Resource
{
    protected static ?string $model = ServiceRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::DueDiligence;

    protected static ?string $navigationLabel = 'Mis solicitudes';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'solicitud';

    protected static ?string $pluralModelLabel = 'solicitudes';

    protected static ?string $recordTitleAttribute = 'code';

    public static function canViewAny(): bool
    {
        return self::actor()->checkPermissionTo(Permission::ServiceRequests->value);
    }

    public static function canCreate(): bool
    {
        return Gate::allows('create', ServiceRequest::class);
    }

    public static function canEdit(Model $record): bool
    {
        return Gate::allows('update', $record);
    }

    public static function getEloquentQuery(): Builder
    {
        return ServiceRequest::constrainToVisible(parent::getEloquentQuery()->with(['user.company']), self::actor());
    }

    public static function form(Schema $schema): Schema
    {
        return ServiceRequestForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('user.company.name')->label('Empresa')->searchable()->toggleable()
                    ->visible(fn () => self::actor()->hasAnyPermissionOf(Permission::ScopeCompanyRequests, Permission::ScopeAssignedCompanies, Permission::ScopeAllRequests, Permission::Root)),
                TextColumn::make('user.name')->label('Usuario')->formatStateUsing(fn (ServiceRequest $record) => $record->user->fullName())->toggleable(),
                TextColumn::make('type_service')->label('Servicio')->badge()
                    ->formatStateUsing(fn (string $state) => CatalogItem::labelFor(Catalog::ServiceTypes, $state))
                    ->color(fn (string $state) => CatalogItem::colorFor(Catalog::ServiceTypes, $state)),
                TextColumn::make('name_of_the_evaluated')->label('Evaluado')->searchable()->wrap(),
                TextColumn::make('identification_number')->label('Identificación')->searchable(),
                TextColumn::make('counterparty')->label('Contraparte')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('person_type')->label('Tipo de persona')->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn (?string $state) => CatalogItem::labelFor(Catalog::PersonTypes, $state)),
                TextColumn::make('status')->label('Estado')->badge()->sortable(),
                TextColumn::make('result')->label('Resultado')->badge()->placeholder('—')
                    ->formatStateUsing(fn (?string $state) => CatalogItem::labelFor(Catalog::Results, $state))
                    ->color(fn (?string $state) => CatalogItem::colorFor(Catalog::Results, $state)),
                IconColumn::make('is_pep')->label('PEP')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Solicitada')->dateTime('d/m/Y h:i A')->sortable(),
                TextColumn::make('validity')->label('Vigencia')->badge()
                    ->state(fn (ServiceRequest $record) => $record->created_at ? RequestValidity::for($record->created_at) : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(ServiceRequestStatus::class)->multiple(),
                SelectFilter::make('type_service')->label('Servicio')->options(fn () => CatalogItem::options(Catalog::ServiceTypes)),
                SelectFilter::make('company')->label('Empresa')
                    ->relationship('user.company', 'name')->searchable()->preload()
                    ->visible(fn () => self::actor()->hasAnyPermissionOf(Permission::ScopeCompanyRequests, Permission::ScopeAssignedCompanies, Permission::ScopeAllRequests, Permission::Root)),
                TernaryFilter::make('is_pep')->label('¿Es PEP?'),
                Filter::make('created_at')->label('Fecha de solicitud')
                    ->schema([
                        DatePicker::make('from')->label('Solicitada desde'),
                        DatePicker::make('until')->label('Solicitada hasta'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([
                ActionGroup::make([
                    self::infoAction(),
                    self::reportsAction(),
                    EditAction::make()->label('Corregir'),
                    self::ddiDocumentsAction(),
                    Action::make('cancel')->label('Cancelar')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('La solicitud quedará cancelada y no se procesará.')
                        ->visible(fn (ServiceRequest $record) => Gate::allows('cancel', $record))
                        ->action(function (ServiceRequest $record) {
                            app(CancelByClient::class)->handle($record);
                            Notification::make()->success()->title('Solicitud cancelada')->send();
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServiceRequests::route('/'),
            'create' => CreateServiceRequest::route('/create'),
            'edit' => EditServiceRequest::route('/{record}/edit'),
        ];
    }

    private static function infoAction(): ViewAction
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

    private static function reportsAction(): Action
    {
        return Action::make('reports')->label('Informes')->icon(Heroicon::OutlinedDocumentCheck)->color('success')
            ->visible(fn (ServiceRequest $record) => $record->documents()->whereIn('kind', self::reportKinds())->exists())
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

    private static function ddiDocumentsAction(): Action
    {
        $storage = app(DocumentStorage::class);

        return Action::make('ddiDocuments')->label('Adjuntar documentos DDI')->icon(Heroicon::OutlinedPaperClip)->color('warning')
            ->visible(fn (ServiceRequest $record) => UploadDdiDocuments::isPending($record) && Gate::allows('view', $record))
            ->modalDescription(fn (ServiceRequest $record) => "Documentos solicitados: {$record->ddi_requested_docs}")
            ->schema(fn (ServiceRequest $record) => [
                FileUpload::make('files')->label('Documentos')->multiple()->required()
                    ->helperText('Solo se pueden adjuntar una vez.')
                    ->disk($storage->disk())
                    ->directory($storage->directory((string) $record->user->company?->name, (string) $record->identification_number))
                    ->acceptedFileTypes(config('compliance.documents.accepted_types'))
                    ->maxSize((int) config('compliance.documents.max_size_kb')),
            ])
            ->action(function (ServiceRequest $record, array $data) {
                app(UploadDdiDocuments::class)->handle(self::actor(), $record, array_values($data['files']));
                Notification::make()->success()->title('Documentos adjuntados')->send();
            });
    }

    /** @return list<string> */
    private static function reportKinds(): array
    {
        return [ServiceRequestDocumentKind::ResultReport->value, ServiceRequestDocumentKind::Concept->value, ServiceRequestDocumentKind::CustomConcept->value];
    }

    /** Lista HTML de enlaces firmados: los documentos del cliente o los informes. */
    private static function documentLinks(ServiceRequest $record, bool $client): string
    {
        $storage = app(DocumentStorage::class);

        $documents = $record->documents()
            ->when($client, fn ($q) => $q->whereNotIn('kind', self::reportKinds()), fn ($q) => $q->whereIn('kind', self::reportKinds()))
            ->get();

        if ($documents->isEmpty()) {
            return '—';
        }

        return $documents->map(function ($document) use ($storage) {
            $label = $document->systemKind()?->getLabel() ?? CatalogItem::labelFor(Catalog::DocumentKinds, $document->kind);
            $suffix = $document->position > 0 ? ' '.($document->position + 1) : '';

            return '<a class="text-primary-600 underline" target="_blank" href="'.e($storage->signedUrl($document)).'">'.e($label.$suffix).'</a>';
        })->implode('<br>');
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
