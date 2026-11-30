<?php

namespace App\Filament\Resources\Assistant\Sections;

use App\Enums\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Assistant\Sections\Pages\ManageSections;
use App\Filament\Support\SpanishLabels;
use App\Models\Assistant\Section;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Manual del asistente: lo que sabe de cada parte de la plataforma y para qué permiso. Solo Root. */
class SectionResource extends Resource
{
    use SpanishLabels;

    protected static ?string $model = Section::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 61;

    protected static ?string $slug = 'asistente/manual';

    public static function getModelLabel(): string
    {
        return __('assistant.sections.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('assistant.sections.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('assistant.sections.nav');
    }

    public static function canViewAny(): bool
    {
        return self::isRoot();
    }

    public static function canCreate(): bool
    {
        return self::isRoot();
    }

    public static function canEdit(Model $record): bool
    {
        return self::isRoot();
    }

    public static function canDelete(Model $record): bool
    {
        return self::isRoot();
    }

    public static function isRoot(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->checkPermissionTo(Permission::Root->value) ?? false;
    }

    /** @return array<string, string> */
    public static function permissionOptions(): array
    {
        return collect(Permission::cases())->mapWithKeys(fn (Permission $p) => [$p->value => $p->getLabel()])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label(__('assistant.sections.title'))->required()->maxLength(255),
            Select::make('permission')->label(__('assistant.sections.permission'))
                ->options(self::permissionOptions())->placeholder(__('assistant.sections.everyone'))->searchable(),
            Textarea::make('body')->label(__('assistant.sections.body'))->helperText(__('assistant.sections.body_help'))
                ->required()->rows(12)->maxLength(10000)->columnSpanFull(),
            Repeater::make('videos')->label(__('assistant.sections.videos'))->helperText(__('assistant.sections.videos_help'))
                ->schema([
                    TextInput::make('title')->label(__('assistant.sections.video_title'))->required()->maxLength(120),
                    Select::make('path')->label(__('assistant.sections.video_file'))->options(fn () => Section::videoOptions())->required()
                        ->in(fn () => array_keys(Section::videoOptions())),
                ])
                ->columns(2)->defaultItems(0)->addActionLabel(__('assistant.sections.add_video'))->reorderable()->columnSpanFull(),
            TextInput::make('sort_order')->label(__('assistant.sections.sort_order'))->numeric()->default(100)->minValue(0),
            Toggle::make('is_active')->label(__('assistant.sections.is_active'))->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('title')->label(__('assistant.sections.title'))->searchable()->wrap()
                    ->description(fn (Section $record) => mb_strimwidth(str_replace("\n", ' ', $record->body), 0, 120, '…')),
                TextColumn::make('permission')->label(__('assistant.sections.permission'))->badge()->color('gray')
                    ->formatStateUsing(fn (?string $state) => self::permissionOptions()[$state] ?? $state)
                    ->placeholder(__('assistant.sections.everyone')),
                TextColumn::make('videos')->label(__('assistant.sections.videos'))->badge()->color('info')
                    ->state(fn (Section $record) => trans_choice('assistant.sections.videos_count', count($record->guideVideos()), ['count' => count($record->guideVideos())])),
                TextColumn::make('is_active')->label(__('assistant.sections.is_active'))->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? __('ui.companies.active') : __('ui.companies.inactive'))
                    ->color(fn (bool $state) => $state ? 'success' : 'gray'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSections::route('/'),
        ];
    }
}
