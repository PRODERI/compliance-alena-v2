<?php

namespace App\Filament\Resources\ServiceRequests\Schemas;

use App\Enums\Catalog;
use App\Enums\DocumentRequirement;
use App\Enums\ServiceRequestStatus;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestDocument;
use App\Models\User;
use App\Services\DocumentStorage;
use App\Services\ServiceRequests\RequestFormRules;
use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Formulario de nueva solicitud (v1: CreateServiceRequestLivewire). Opciones, reglas de validación y
 * documentos pedidos salen de los catálogos y de los tipos de contraparte; nada está escrito aquí.
 */
class ServiceRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(__('ui.correction.rejected_title'))
                ->description(fn (?ServiceRequest $record) => trim(($record->operador_to_customer_comment ?? '').' '.__('ui.correction.rejected_help')))
                ->danger()->columnSpanFull()
                ->visible(fn (?ServiceRequest $record) => $record?->status === ServiceRequestStatus::Rejected),
            ...self::whoComponents(),
            ...self::documentComponents(),
        ]);
    }

    /**
     * La misma solicitud en tres pasos, para crearla (Nueva solicitud). Cada paso explica en palabras
     * sencillas qué se pide y por qué (lang/es/ui.php, ui.steps).
     *
     * @return list<Step>
     */
    public static function steps(): array
    {
        return [
            Step::make(__('ui.steps.who.label'))->icon(Heroicon::OutlinedUser)->description(__('ui.steps.who.description'))
                ->schema([self::help('who'), ...self::whoComponents()]),
            Step::make(__('ui.steps.documents.label'))->icon(Heroicon::OutlinedDocumentArrowUp)->description(__('ui.steps.documents.description'))
                ->schema([self::help('documents'), ...self::documentComponents()]),
            Step::make(__('ui.steps.review.label'))->icon(Heroicon::OutlinedPaperAirplane)->description(__('ui.steps.review.description'))
                ->schema([
                    self::help('review'),
                    View::make('filament.service-requests.review-summary')->columnSpanFull()
                        ->viewData(fn (Get $get) => self::reviewSummary($get)),
                ]),
        ];
    }

    /**
     * Lo que se va a enviar, como lo guardará SaveServiceRequest (nombre en mayúsculas, etiquetas del catálogo).
     *
     * @return array<string, mixed>
     */
    private static function reviewSummary(Get $get): array
    {
        $files = fn (mixed $value) => collect(is_array($value) ? $value : [$value])->filter()
            ->map(fn (mixed $file) => $file instanceof TemporaryUploadedFile ? $file->getClientOriginalName() : basename((string) $file))
            ->values()->all();

        $documents = CatalogItem::active(Catalog::DocumentKinds)
            ->map(fn (CatalogItem $kind) => ['label' => $kind->label, 'files' => $files($get("documents.{$kind->value}"))])
            ->filter(fn (array $document) => $document['files'] !== [])
            ->values()->all();

        $members = collect((array) $get('members'))
            ->filter(fn (mixed $member) => is_array($member) && filled($member['name'] ?? null))
            ->map(fn (array $member) => [
                'name' => mb_strtoupper(trim((string) $member['name'])),
                'detail' => implode(' · ', array_filter([
                    trim((CatalogItem::labelFor(Catalog::DocumentTypes, $member['type_document'] ?? null) ?? '').' '.($member['identification_number'] ?? '')),
                    CatalogItem::labelFor(Catalog::MemberRoles, $member['role'] ?? null),
                ])),
            ])
            ->values()->all();

        $counterparty = $get('counterparty');
        if (filled($counterparty) && filled($get('counterparty_detail'))) {
            $counterparty .= ' ('.$get('counterparty_detail').')';
        }

        return [
            'evaluated' => filled($get('name_of_the_evaluated')) ? mb_strtoupper(trim((string) $get('name_of_the_evaluated'))) : null,
            'documentType' => CatalogItem::labelFor(Catalog::DocumentTypes, $get('type_document')),
            'identification' => $get('identification_number'),
            'service' => CatalogItem::labelFor(Catalog::ServiceTypes, $get('type_service')),
            'personType' => CatalogItem::labelFor(Catalog::PersonTypes, $get('person_type')),
            'counterparty' => $counterparty,
            'contact' => [
                ...(self::rules()->requiresLegalRepresentative($get('counterparty'), $get('person_type')) ? [
                    __('ui.steps.review.legal_representative') => implode(' · ', array_filter([$get('legal_representative_name'), $get('legal_representative_identification')])),
                ] : []),
                __('ui.steps.review.city') => $get('city'),
                __('ui.steps.review.workstation') => $get('workstation'),
                __('ui.steps.review.phones') => implode(' · ', array_filter([$get('phone_1'), $get('phone_2')])),
                __('ui.steps.review.address') => $get('address'),
            ],
            'documents' => $documents,
            'members' => $members,
            'comment' => $get('customer_comment'),
        ];
    }

    private static function help(string $step): Callout
    {
        return Callout::make(__("ui.steps.{$step}.help_title"))->description(__("ui.steps.{$step}.help"))->info()->columnSpanFull();
    }

    /** @return list<Section> */
    private static function whoComponents(): array
    {
        return [
            Section::make('Servicio')->columnSpanFull()->schema([
                Select::make('type_service')->label('Tipo de servicio')->required()->live()
                    ->helperText('Servicios que su empresa tiene contratados.')
                    ->options(fn (?ServiceRequest $record) => self::rules()->serviceTypeOptions(self::owner($record)))
                    ->afterStateUpdated(fn (callable $set) => $set('counterparty', null)),
            ]),
            Section::make('Datos del evaluado')->columnSpanFull()
                ->visible(fn (Get $get) => filled($get('type_service')))
                ->schema([
                    Fieldset::make('Identificación')->columns(3)->schema([
                        Select::make('person_type')->label('Tipo de persona')->required()->live()
                            ->helperText('Natural si es una persona; jurídica si es una empresa o entidad.')
                            ->options(fn () => CatalogItem::options(Catalog::PersonTypes)),
                        Select::make('type_document')->label('Tipo de documento')->required()->live()
                            ->helperText('Documento con el que se identifica la persona o empresa.')
                            ->options(fn () => CatalogItem::options(Catalog::DocumentTypes)),
                        TextInput::make('identification_number')->label('Número de identificación')->required()
                            ->helperText(fn (Get $get) => self::identificationHint($get('type_document')) ?? 'Sin puntos, guiones ni espacios.')
                            ->rules(fn (Get $get, ?ServiceRequest $record) => [
                                ...self::identificationRules($get('type_document')),
                                function (string $attribute, mixed $value, Closure $fail) use ($get, $record) {
                                    if ($existing = self::rules()->openDuplicate(self::owner($record), $get('type_document'), (string) $value, $record?->id)) {
                                        $fail(self::rules()->duplicateMessage($existing));
                                    }
                                },
                            ])
                            ->validationMessages(['regex' => 'Solo números, sin puntos, guiones ni espacios.']),
                        TextInput::make('name_of_the_evaluated')->label('Nombre o razón social')->required()->maxLength(255)->columnSpanFull()
                            ->helperText('Tal como aparece en el documento de identidad o en el RUT.'),
                    ]),
                    Fieldset::make('Relación con su empresa')->columns(3)->schema([
                        Select::make('counterparty')->label('Contraparte')->required()->live()->searchable()
                            ->helperText('Relación comercial con la persona o entidad a verificar.')
                            ->options(fn (Get $get, ?ServiceRequest $record) => self::rules()->counterpartyOptions(self::owner($record), $get('type_service'))),
                        TextInput::make('counterparty_detail')->label('¿Cuál?')->required()->maxLength(100)
                            ->helperText('Describa la relación, por ejemplo: arrendador.')
                            ->visible(fn (Get $get) => self::rules()->counterpartyRequiresDetail($get('counterparty'))),
                        TextInput::make('workstation')->label('Cargo')->maxLength(100)
                            ->helperText('Cargo que ocupa u ocupará la persona (opcional).'),
                    ]),
                    Fieldset::make('Representante legal')->columns(3)
                        ->visible(fn (Get $get) => self::rules()->requiresLegalRepresentative($get('counterparty'), $get('person_type')))
                        ->schema([
                            TextInput::make('legal_representative_name')->label('Nombre completo')->required()->maxLength(255)->columnSpan(2)
                                ->validationAttribute('nombre del representante legal')
                                ->helperText('Tal como aparece en el certificado de existencia y representación legal.'),
                            TextInput::make('legal_representative_identification')->label('Número de identificación')->required()->maxLength(50)
                                ->validationAttribute('identificación del representante legal')
                                ->helperText('Número de documento, sin puntos, guiones ni espacios.'),
                        ]),
                    Fieldset::make('Contacto y ubicación')->columns(3)->schema([
                        TextInput::make('address')->label('Dirección')->required()->maxLength(255)->columnSpan(2)
                            ->helperText('Dirección de residencia o domicilio principal.'),
                        TextInput::make('city')->label('Ciudad')->required()->maxLength(255)
                            ->helperText('Ciudad de la dirección.'),
                        TextInput::make('phone_1')->label('Teléfono 1')->tel()->maxLength(50)
                            ->helperText('Número de contacto principal (opcional).'),
                        TextInput::make('phone_2')->label('Teléfono 2')->tel()->maxLength(50)
                            ->helperText('Otro número de contacto (opcional).'),
                    ]),
                ]),
            Section::make('Miembros adicionales')->columnSpanFull()
                ->description('Representantes legales, accionistas, junta directiva, etc.')
                ->visible(fn (Get $get) => (bool) CatalogItem::item(Catalog::PersonTypes, $get('person_type'))?->setting('allows_members'))
                ->schema([
                    Repeater::make('members')->hiddenLabel()->columns(4)->defaultItems(0)->reorderable(false)
                        ->addActionLabel('Agregar miembro')
                        ->schema([
                            Select::make('type_document')->label('Tipo de documento')
                                ->options(fn () => CatalogItem::active(Catalog::DocumentTypes)
                                    ->filter(fn (CatalogItem $item) => $item->setting('allowed_for_members', true))
                                    ->pluck('label', 'value')->all()),
                            TextInput::make('identification_number')->label('Identificación')->maxLength(50),
                            TextInput::make('name')->label('Nombre completo')->maxLength(255),
                            Select::make('role')->label('Rol')->options(fn () => CatalogItem::options(Catalog::MemberRoles)),
                        ]),
                ]),
        ];
    }

    /** @return list<Section> */
    private static function documentComponents(): array
    {
        return [
            Section::make('Documentos')->columnSpanFull()->columns(2)
                ->visible(fn (Get $get) => filled($get('counterparty')) && filled($get('person_type')))
                ->schema(fn () => self::documentFields()),
            Section::make('Comentarios')->columnSpanFull()->schema([
                Textarea::make('customer_comment')->hiddenLabel()->rows(3)->maxLength(5000)
                    ->placeholder('Información adicional para el equipo que hará la verificación (opcional).'),
            ]),
        ];
    }

    /** @return list<FileUpload> */
    private static function documentFields(): array
    {
        $storage = app(DocumentStorage::class);

        return CatalogItem::active(Catalog::DocumentKinds)->map(function (CatalogItem $document) use ($storage) {
            $requirement = fn (Get $get) => self::rules()->documentRequirement($get('counterparty'), $get('person_type'), $document, $get('type_service'));

            return FileUpload::make("documents.{$document->value}")
                ->label($document->label)
                ->disk($storage->disk())
                ->directory(fn (Get $get, ?ServiceRequest $record) => $storage->directory(
                    (string) self::owner($record)->company?->name,
                    (string) $get('identification_number'),
                ))
                ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => $document->value.'-'.uniqid('DOC').'.'.($file->guessExtension() ?: 'bin'))
                ->acceptedFileTypes(config('compliance.documents.accepted_types'))
                ->maxSize((int) config('compliance.documents.max_size_kb'))
                ->helperText(fn (?ServiceRequest $record) => self::uploadedHint($record, $document->value))
                ->visible(fn (Get $get) => $requirement($get) !== DocumentRequirement::Hidden)
                ->required(fn (Get $get, ?ServiceRequest $record) => $requirement($get) === DocumentRequirement::Required
                    && ! $record?->documents()->where('kind', $document->value)->exists());
        })->values()->all();
    }

    /** Al corregir: qué hay cargado de ese tipo, para que solo se suba lo que falta o hay que cambiar. */
    private static function uploadedHint(?ServiceRequest $record, string $kind): ?string
    {
        $names = $record?->documents->where('kind', $kind)
            ->map(fn (ServiceRequestDocument $document) => $document->original_name ?: basename($document->path))
            ->values()->all() ?? [];

        return $names === [] ? null : __('ui.correction.uploaded', ['files' => implode(', ', $names)]);
    }

    /** @return list<string> */
    private static function identificationRules(?string $documentType): array
    {
        $item = CatalogItem::item(Catalog::DocumentTypes, $documentType);
        $rules = [];

        if ($item?->setting('numeric')) {
            $rules[] = 'regex:/^[0-9]+$/';
        }
        if ($min = $item?->setting('min_length')) {
            $rules[] = "min:{$min}";
        }
        if ($max = $item?->setting('max_length')) {
            $rules[] = "max:{$max}";
        }

        return $rules;
    }

    private static function identificationHint(?string $documentType): ?string
    {
        $item = CatalogItem::item(Catalog::DocumentTypes, $documentType);
        $min = $item?->setting('min_length');
        $max = $item?->setting('max_length');

        return match (true) {
            $min !== null && $min === $max => "Exactamente {$min} dígitos.",
            $min !== null && $max !== null => "Entre {$min} y {$max} dígitos.",
            $max !== null => "Máximo {$max} caracteres.",
            default => null,
        };
    }

    private static function rules(): RequestFormRules
    {
        return app(RequestFormRules::class);
    }

    /** Al corregir una solicitud, las opciones son las de quien la creó. */
    private static function owner(?ServiceRequest $record): User
    {
        /** @var User */
        return $record->user ?? auth()->user();
    }
}
