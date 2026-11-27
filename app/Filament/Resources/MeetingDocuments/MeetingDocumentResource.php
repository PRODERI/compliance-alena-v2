<?php

namespace App\Filament\Resources\MeetingDocuments;

use App\Actions\Meetings\SignatureFlow;
use App\Enums\Catalog;
use App\Enums\MeetingSignatureStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\MeetingDocuments\Pages\CreateMeetingDocument;
use App\Filament\Resources\MeetingDocuments\Pages\EditMeetingDocument;
use App\Filament\Resources\MeetingDocuments\Pages\ListMeetingDocuments;
use App\Filament\Support\SpanishLabels;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use App\Models\User;
use App\Services\Meetings\MeetingPdf;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * Actas de reunión (v1: Livewire/MettingDocument/* y MettingDocumentController). Cada quien ve las suyas,
 * salvo quien tiene can_view_all_actas (corrige §1.3: en v1 no había autorización).
 */
class MeetingDocumentResource extends Resource
{
    use SpanishLabels;

    protected static ?string $model = MeetingDocument::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Meetings;

    protected static ?string $navigationLabel = 'Actas de reunión';

    protected static ?string $modelLabel = 'acta';

    protected static ?string $pluralModelLabel = 'actas de reunión';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['company', 'user'])
            ->withCount(['signatures', 'signatures as answered_count' => fn (Builder $q) => $q->whereNotNull('approved')])
            ->when(! self::actor()->can_view_all_actas, fn (Builder $q) => $q->where('user_id', self::actor()->id));
    }

    public static function form(Schema $schema): Schema
    {
        $evidences = (array) config('compliance.meetings.evidences');

        return $schema->components([
            Section::make('Reunión')->icon(Heroicon::OutlinedCalendarDays)->description(__('ui.forms.meeting'))->columnSpanFull()->columns(3)->schema([
                TextInput::make('name')->label('Nombre de la reunión')->required()->maxLength(255)->columnSpan(2),
                Select::make('company_id')->label('Cliente')->required()->searchable()
                    ->options(fn () => Company::query()->orderBy('name')->pluck('name', 'id')->all()),
                DatePicker::make('date')->label('Fecha')->required()->maxDate(now())->default(now()),
                TimePicker::make('date_start')->label('Hora de inicio')->required()->seconds(false),
                TimePicker::make('date_end')->label('Hora de finalización')->required()->seconds(false)->default(now()->format('H:i')),
                Select::make('modality')->label('Modalidad')->required()
                    ->options(fn () => CatalogItem::options(Catalog::MeetingModalities))
                    ->default(fn () => CatalogItem::defaultValue(Catalog::MeetingModalities)),
            ]),
            Section::make('Contenido')->icon(Heroicon::OutlinedPencilSquare)->description(__('ui.forms.meeting_content'))->columnSpanFull()->schema([
                Textarea::make('objective')->label('Objetivo')->required()->rows(3),
                Textarea::make('work_schedule')->label('Agenda / cronograma de trabajo')->required()->rows(3),
                Textarea::make('performed_activities')->label('Actividades realizadas')->required()->rows(4),
                Textarea::make('conclusions_and_commitments')->label('Conclusiones y compromisos')->required()->rows(4),
            ]),
            Section::make('Asistentes')->icon(Heroicon::OutlinedUserGroup)->columnSpanFull()
                ->description('Si un correo ya existe, se reutiliza el asistente y se actualizan su nombre y cargo.')
                ->schema([
                    Repeater::make('assistants')->hiddenLabel()->columns(4)->minItems(1)->required()
                        ->addActionLabel('Agregar asistente')
                        ->default(fn () => [[
                            'fullname' => self::actor()->fullName(),
                            'position' => self::actor()->profile?->workstation,
                            'email' => self::actor()->email,
                            'type' => self::organizerType(),
                        ]])
                        ->schema([
                            TextInput::make('fullname')->label('Nombre completo')->required()->maxLength(255)
                                ->datalist(fn () => MeetingAssistant::query()->orderBy('fullname')->limit(500)->pluck('fullname')->all()),
                            TextInput::make('position')->label('Cargo')->required()->maxLength(255),
                            TextInput::make('email')->label('Correo')->email()->required()->maxLength(255),
                            // El organizador queda fijo en su fila y no se ofrece a los demás: hay uno por acta.
                            Select::make('type')->label('Tipo')->required()
                                ->options(fn (?string $state) => collect(CatalogItem::options(Catalog::MeetingAssistantTypes))
                                    ->when($state !== self::organizerType(), fn ($options) => $options->except(self::organizerType()))
                                    ->all())
                                ->disabled(fn (?string $state) => $state === self::organizerType())->dehydrated()
                                ->default(fn () => CatalogItem::defaultValue(Catalog::MeetingAssistantTypes)),
                        ]),
                ]),
            Section::make(__('ui.forms.evidences'))->icon(Heroicon::OutlinedPaperClip)->columnSpanFull()
                ->description(__('ui.forms.evidences_help', ['files' => $evidences['max_files'], 'mb' => round($evidences['max_size_kb'] / 1024)]))
                ->schema([
                    FileUpload::make('evidences')->hiddenLabel()->multiple()->openable()->downloadable()
                        ->storeFileNamesIn('evidence_names')
                        ->disk($evidences['disk'])
                        ->directory(fn (Get $get, ?MeetingDocument $record) => str_replace('{code}', $record->code ?? 'nuevas', (string) $evidences['directory']))
                        ->maxFiles((int) $evidences['max_files'])
                        ->maxSize((int) $evidences['max_size_kb'])
                        ->acceptedFileTypes($evidences['accepted_types']),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->searchable()->fontFamily('mono'),
                TextColumn::make('name')->label('Reunión')->searchable()->wrap(),
                TextColumn::make('company.name')->label('Cliente')->searchable()->wrap(),
                TextColumn::make('date')->label('Fecha')->date('d/m/Y')->sortable(),
                TextColumn::make('user.name')->label('Creada por')
                    ->formatStateUsing(fn (MeetingDocument $record) => $record->user->fullName())
                    ->visible(fn () => self::actor()->can_view_all_actas),
                TextColumn::make('signature_status')->label('Firmas')->badge()
                    ->description(fn (MeetingDocument $record) => "{$record->getAttribute('answered_count')} de {$record->getAttribute('signatures_count')}"),
            ])
            ->filters([
                SelectFilter::make('signature_status')->label('Firmas')->options(MeetingSignatureStatus::class),
                SelectFilter::make('company_id')->label('Cliente')->relationship('company', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                ActionGroup::make([
                    self::signaturesAction(),
                    EditAction::make(),
                    Action::make('requestSignatures')->label('Enviar solicitudes de firma')->icon(Heroicon::OutlinedPaperAirplane)
                        ->requiresConfirmation()->modalDescription('Se envía a cada asistente el borrador con los enlaces para aprobar o rechazar.')
                        ->visible(fn (MeetingDocument $record) => Gate::allows('update', $record))
                        ->action(fn (MeetingDocument $record) => self::notifySent(app(SignatureFlow::class)->requestSignatures($record))),
                    Action::make('resendPending')->label('Reenviar a pendientes')->icon(Heroicon::OutlinedArrowPath)
                        ->requiresConfirmation()->modalDescription('Solo a quienes no han aprobado el acta.')
                        ->visible(fn (MeetingDocument $record) => Gate::allows('update', $record) && $record->signature_status !== MeetingSignatureStatus::AllSigned)
                        ->action(fn (MeetingDocument $record) => self::notifySent(app(SignatureFlow::class)->requestSignatures($record, onlyPending: true))),
                    Action::make('sendSigned')->label('Enviar acta firmada')->icon(Heroicon::OutlinedEnvelope)->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (MeetingDocument $record) => Gate::allows('update', $record) && $record->signature_status === MeetingSignatureStatus::AllSigned)
                        ->action(fn (MeetingDocument $record) => self::notifySent(app(SignatureFlow::class)->sendSigned($record))),
                    Action::make('downloadPdf')->label('Descargar PDF')->icon(Heroicon::OutlinedArrowDownTray)
                        ->action(function (MeetingDocument $record) {
                            $pdf = app(MeetingPdf::class);

                            return response()->streamDownload(fn () => print ($pdf->render($record, withSignatures: true)), $pdf->fileName($record));
                        }),
                    DeleteAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMeetingDocuments::route('/'),
            'create' => CreateMeetingDocument::route('/create'),
            'edit' => EditMeetingDocument::route('/{record}/edit'),
        ];
    }

    private static function signaturesAction(): Action
    {
        return Action::make('signatures')->label('Estado de firmas')->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(fn (MeetingDocument $record) => "Firmas del acta {$record->code}")
            ->modalSubmitAction(false)->modalCancelActionLabel('Cerrar')->modalWidth('4xl')
            ->schema([
                RepeatableEntry::make('signatures')->hiddenLabel()->columns(5)
                    ->state(fn (MeetingDocument $record) => $record->signatures()->with('assistant')->orderBy('id')->get())
                    ->schema([
                        TextEntry::make('assistant.fullname')->label('Asistente'),
                        TextEntry::make('type')->label('Tipo'),
                        TextEntry::make('approved')->label('Firma')->badge()
                            ->state(fn ($record) => match ($record->approved) {
                                true => 'Aprobó', false => 'Rechazó', default => 'Pendiente'
                            })
                            ->color(fn ($state) => match ($state) {
                                'Aprobó' => 'success', 'Rechazó' => 'danger', default => 'gray'
                            }),
                        TextEntry::make('approval_date')->label('Fecha')->dateTime('d/m/Y h:i A')->placeholder('—'),
                        TextEntry::make('comment')->label('Comentario')->placeholder('—'),
                    ]),
            ]);
    }

    private static function notifySent(int $count): void
    {
        Notification::make()->success()->title("Se enviaron {$count} correo(s).")->send();
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }

    /** Tipo de asistente del organizador: el ítem del catálogo marcado como organizer o, si ninguno, el primero. */
    public static function organizerType(): ?string
    {
        $types = CatalogItem::active(Catalog::MeetingAssistantTypes);

        return ($types->first(fn (CatalogItem $item) => (bool) $item->setting('organizer')) ?? $types->first())?->value;
    }
}
