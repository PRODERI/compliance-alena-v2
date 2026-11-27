<?php

namespace App\Filament\Resources\ServiceRequests\Schemas;

use App\Enums\Catalog;
use App\Enums\DocumentRequirement;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentStorage;
use App\Services\ServiceRequests\RequestFormRules;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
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
            Section::make('Servicio')->columnSpanFull()->schema([
                Select::make('type_service')->label('Tipo de servicio')->required()->live()
                    ->options(fn (?ServiceRequest $record) => self::rules()->serviceTypeOptions(self::owner($record)))
                    ->afterStateUpdated(fn (callable $set) => $set('counterparty', null)),
            ]),
            Section::make('Datos del evaluado')->columnSpanFull()->columns(3)
                ->visible(fn (Get $get) => filled($get('type_service')))
                ->schema([
                    Select::make('type_document')->label('Tipo de documento')->required()->live()
                        ->options(fn () => CatalogItem::options(Catalog::DocumentTypes)),
                    TextInput::make('identification_number')->label('Número de identificación')->required()
                        ->helperText(fn (Get $get) => self::identificationHint($get('type_document')))
                        ->rules(fn (Get $get) => self::identificationRules($get('type_document')))
                        ->validationMessages(['regex' => 'Solo números, sin puntos, guiones ni espacios.']),
                    TextInput::make('name_of_the_evaluated')->label('Nombre o razón social')->required()->maxLength(255),
                    Select::make('person_type')->label('Tipo de persona')->required()->live()
                        ->options(fn () => CatalogItem::options(Catalog::PersonTypes)),
                    Select::make('counterparty')->label('Contraparte')->required()->live()->searchable()
                        ->helperText('Relación comercial con la persona o entidad a verificar.')
                        ->options(fn (Get $get, ?ServiceRequest $record) => self::rules()->counterpartyOptions(self::owner($record), $get('type_service'))),
                    TextInput::make('counterparty_detail')->label('¿Cuál?')->required()->maxLength(100)
                        ->visible(fn (Get $get) => self::rules()->counterpartyRequiresDetail($get('counterparty'))),
                    TextInput::make('workstation')->label('Cargo')->maxLength(100)
                        ->helperText('Cargo que ocupa u ocupará la persona (opcional).'),
                    TextInput::make('phone_1')->label('Teléfono 1')->tel()->maxLength(50),
                    TextInput::make('phone_2')->label('Teléfono 2')->tel()->maxLength(50),
                    TextInput::make('address')->label('Dirección')->maxLength(255),
                    TextInput::make('city')->label('Ciudad')->required()->maxLength(255),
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
            Section::make('Documentos')->columnSpanFull()->columns(2)
                ->visible(fn (Get $get) => filled($get('counterparty')) && filled($get('person_type')))
                ->schema(fn () => self::documentFields()),
            Section::make('Comentarios')->columnSpanFull()->schema([
                Textarea::make('customer_comment')->hiddenLabel()->rows(3)->maxLength(5000)
                    ->placeholder('Información adicional para el equipo que hará la verificación (opcional).'),
            ]),
        ]);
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
                ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => $document->value.'-'.uniqid('DOC').'.'.$file->getClientOriginalExtension())
                ->acceptedFileTypes(config('compliance.documents.accepted_types'))
                ->maxSize((int) config('compliance.documents.max_size_kb'))
                ->visible(fn (Get $get) => $requirement($get) !== DocumentRequirement::Hidden)
                ->required(fn (Get $get, ?ServiceRequest $record) => $requirement($get) === DocumentRequirement::Required
                    && ! $record?->documents()->where('kind', $document->value)->exists());
        })->values()->all();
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
