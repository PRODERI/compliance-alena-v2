<?php

namespace App\Filament\Pages\Assistant;

use App\Enums\Permission;
use App\Filament\NavigationGroup;
use App\Models\Assistant\Setting;
use App\Models\User;
use App\Services\Assistant\AssistantService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * Cómo responde el asistente de ayuda: proveedor, modelo, instrucciones, aviso flotante y límites. Solo Root.
 *
 * @property-read Schema $form
 */
class AssistantSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $slug = 'asistente';

    protected static ?int $navigationSort = 60;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('assistant.settings.title');
    }

    public function getTitle(): string|Htmlable
    {
        return __('assistant.settings.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('assistant.settings.help');
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->checkPermissionTo(Permission::Root->value) ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(collect(array_keys(Setting::defaults()))->mapWithKeys(fn (string $key) => [$key => Setting::get($key)])->all());
    }

    public function form(Schema $schema): Schema
    {
        $providers = collect(AssistantService::PROVIDERS)->keys()
            ->mapWithKeys(fn (string $key) => [$key => (string) config("assistant.providers.{$key}.label")])->all();

        return $schema->statePath('data')->components([
            Section::make(__('assistant.settings.general'))->description(__('assistant.settings.general_help'))
                ->icon(Heroicon::OutlinedCog6Tooth)->aside()->columns(2)->schema([
                    Toggle::make('enabled')->label(__('assistant.settings.enabled'))->columnSpanFull(),
                    Select::make('provider')->label(__('assistant.settings.provider'))->required()->options($providers)->live()
                        ->afterStateUpdated(fn (?string $state, Set $set) => $set('model', (string) config("assistant.providers.{$state}.default_model"))),
                    Select::make('model')->label(__('assistant.settings.model'))->required()->native(false)->columnSpanFull()
                        ->options(fn (Get $get, ?string $state) => self::modelOptions((string) $get('provider'), $state))
                        ->helperText(__('assistant.settings.model_help')),
                    // La clave nunca se devuelve al formulario: solo se escribe una nueva. Se guarda cifrada con APP_KEY.
                    TextInput::make('api_key')->label(__('assistant.settings.api_key'))->password()->revealable()
                        ->autocomplete('new-password')->maxLength(500)->dehydrated(fn (?string $state) => filled($state))
                        ->placeholder(fn (Get $get) => filled(Setting::storedApiKey((string) $get('provider'))) ? __('assistant.settings.api_key_keep') : null)
                        ->helperText(fn (Get $get) => self::keyStatus((string) $get('provider')))
                        ->hintAction(Action::make('removeApiKey')->label(__('assistant.settings.api_key_remove'))->color('danger')
                            ->requiresConfirmation()->modalDescription(__('assistant.settings.api_key_remove_confirm'))
                            ->visible(fn (Get $get) => filled(Setting::storedApiKey((string) $get('provider'))))
                            ->action(function (Get $get) {
                                Setting::setApiKey((string) $get('provider'), null);
                                Notification::make()->title(__('assistant.settings.api_key_removed'))->success()->send();
                            }))
                        ->columnSpanFull(),
                ]),
            Section::make(__('assistant.settings.prompt'))->description(__('assistant.settings.prompt_help'))
                ->icon(Heroicon::OutlinedChatBubbleBottomCenterText)->aside()->schema([
                    Textarea::make('system_prompt')->label(__('assistant.settings.system_prompt'))->required()->rows(16)->maxLength(20000),
                    Actions::make([
                        Action::make('restorePrompt')->label(__('assistant.settings.restore'))->link()->icon(Heroicon::OutlinedArrowUturnLeft)
                            ->action(fn (Set $set) => $set('system_prompt', __('assistant.default_prompt'))),
                    ]),
                ]),
            Section::make(__('assistant.settings.nudge'))->description(__('assistant.settings.nudge_help'))
                ->icon(Heroicon::OutlinedBellAlert)->aside()->columns(2)->schema([
                    Toggle::make('nudge_enabled')->label(__('assistant.settings.nudge_enabled'))->columnSpanFull(),
                    TextInput::make('nudge_every_minutes')->label(__('assistant.settings.nudge_every_minutes'))->required()->integer()->minValue(1)->maxValue(240),
                    TextInput::make('nudge_visible_seconds')->label(__('assistant.settings.nudge_visible_seconds'))->required()->integer()->minValue(3)->maxValue(60),
                    TextInput::make('nudge_text')->label(__('assistant.settings.nudge_text'))->required()->maxLength(160)->columnSpanFull(),
                ]),
            Section::make(__('assistant.settings.closing'))->description(__('assistant.settings.closing_help'))
                ->icon(Heroicon::OutlinedCheckCircle)->aside()->schema([
                    TextInput::make('auto_close_minutes')->label(__('assistant.settings.auto_close_minutes'))->required()->integer()->minValue(1)->maxValue(240),
                    Textarea::make('closing_text')->label(__('assistant.settings.closing_text'))->required()->rows(3)->maxLength(500),
                ]),
            Section::make(__('assistant.settings.limits'))->description(__('assistant.settings.limits_help'))
                ->icon(Heroicon::OutlinedShieldCheck)->aside()->columns(2)->schema([
                    TextInput::make('hourly_limit')->label(__('assistant.settings.hourly_limit'))->required()->integer()->minValue(1)->maxValue(500),
                    TextInput::make('retention_days')->label(__('assistant.settings.retention_days'))->required()->integer()->minValue(7)->maxValue(1825),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('assistant-settings')->livewireSubmitHandler('save')->footer([
                Actions::make([Action::make('save')->label('Guardar ajustes')->submit('save')]),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);

        $state = $this->form->getState();

        foreach (array_intersect_key($state, Setting::defaults()) as $key => $value) {
            Setting::set($key, $value);
        }

        if (filled($state['api_key'] ?? null)) {
            Setting::setApiKey((string) $state['provider'], (string) $state['api_key']);
        }
        $this->data['api_key'] = null;

        Notification::make()->title(__('assistant.settings.saved'))->success()->send();
    }

    /**
     * Modelos sugeridos del proveedor (config/assistant.php). Si el guardado no está en la lista, se agrega para
     * no perderlo.
     *
     * @return array<string, string>
     */
    private static function modelOptions(string $provider, ?string $current): array
    {
        $options = (array) config("assistant.providers.{$provider}.models", []);

        if (filled($current) && ! array_key_exists($current, $options)) {
            $options[$current] = $current;
        }

        return $options;
    }

    /** De dónde sale la clave del proveedor, sin mostrarla: guardada aquí (últimos 4), en el .env o ninguna. */
    private static function keyStatus(string $provider): string
    {
        $stored = Setting::storedApiKey($provider);

        return match (true) {
            filled($stored) => __('assistant.settings.api_key_stored', ['last' => mb_substr((string) $stored, -4)]),
            filled(config("assistant.providers.{$provider}.key")) => __('assistant.settings.api_key_env'),
            default => __('assistant.settings.api_key_missing'),
        };
    }
}
