<?php

namespace App\Filament\Pages\Support;

use App\Enums\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Support\SupportUi;
use App\Models\Support\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Ajustes del módulo de soporte que el negocio cambia sin desplegar (v1: Support/Admin/Settings). Se guardan
 * en support_settings; lo que no esté guardado usa Setting::DEFAULTS.
 *
 * @property-read Schema $form
 */
class SupportSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Support;

    protected static ?string $navigationLabel = 'Ajustes de soporte';

    protected static ?string $title = 'Ajustes de soporte';

    protected static ?string $slug = 'soporte/ajustes';

    protected static ?int $navigationSort = 22;

    private const DAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return SupportUi::actor()->checkPermissionTo(Permission::SupportSettings->value);
    }

    public function mount(): void
    {
        $values = collect(array_keys(Setting::DEFAULTS))->mapWithKeys(fn (string $key) => [$key => Setting::get($key)])->all();
        $values['business_days'] = array_values(array_filter(array_map('trim', explode(',', (string) $values['business_days']))));
        $values['business_hours_start'] = substr((string) $values['business_hours_start'], 0, 5);
        $values['business_hours_end'] = substr((string) $values['business_hours_end'], 0, 5);
        $values['attachments_max_mb'] = max(1, (int) ceil(((int) $values['attachments_max_kb']) / 1024));

        $this->form->fill($values);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Tiempos')->columns(2)->schema([
                $this->int('reopen_window_days', 'Ventana de reapertura', 1, 30, 'días',
                    'Tiempo que tiene el cliente para responder a un ticket resuelto antes de que se cierre.'),
                $this->int('close_reminder_hours', 'Recordatorio antes del cierre', 1, 168, 'horas',
                    'Cuánto antes del cierre automático se avisa al cliente.'),
                $this->int('unassigned_escalation_hours', 'Escalamiento de tickets sin asignar', 1, 168, 'horas',
                    'Tiempo sin asignar tras el cual se avisa a los supervisores.'),
                $this->int('max_reopens', 'Reaperturas máximas', 0, 20, '',
                    'Veces que un ticket puede reabrirse antes de alertar al equipo.'),
            ]),
            Section::make('SLA de resolución')->columns(4)
                ->description('Horas hábiles máximas para resolver un ticket, según su prioridad.')
                ->schema([
                    $this->int('sla_resolution_hours_low', 'Baja', 1, 1000, 'h', 'Horas hábiles.'),
                    $this->int('sla_resolution_hours_medium', 'Media', 1, 1000, 'h', 'Horas hábiles.'),
                    $this->int('sla_resolution_hours_high', 'Alta', 1, 1000, 'h', 'Horas hábiles.'),
                    $this->int('sla_resolution_hours_urgent', 'Urgente', 1, 1000, 'h', 'Horas hábiles.'),
                ]),
            Section::make('Horario hábil')->columns(2)
                ->description('Solo cuentan para el SLA las horas dentro de estos días y este horario.')
                ->schema([
                    CheckboxList::make('business_days')->label('Días hábiles')->required()->minItems(1)->columns(4)
                        ->options(self::DAYS)->columnSpanFull(),
                    TimePicker::make('business_hours_start')->label('Hora de inicio')->required()->seconds(false)->format('H:i')
                        ->before('business_hours_end'),
                    TimePicker::make('business_hours_end')->label('Hora de fin')->required()->seconds(false)->format('H:i')
                        ->after('business_hours_start'),
                ]),
            Section::make('Adjuntos')->columns(2)->schema([
                $this->int('attachments_max_mb', 'Tamaño máximo por archivo', 1, (int) config('support.max_attachment_mb'), 'MB',
                    'Aplica a cada archivo adjunto. El servidor también debe permitir ese tamaño.'),
                $this->int('attachments_max_files', 'Archivos por mensaje', 1, 10, '',
                    'Cantidad máxima de adjuntos al crear un ticket o responder.'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('support-settings')->livewireSubmitHandler('save')->footer([
                Actions::make([Action::make('save')->label('Guardar ajustes')->submit('save')]),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);

        $data = $this->form->getState();
        $data['business_days'] = implode(',', array_map('intval', (array) $data['business_days']));
        $data['attachments_max_kb'] = ((int) $data['attachments_max_mb']) * 1024;
        unset($data['attachments_max_mb']);

        foreach (array_intersect_key($data, Setting::DEFAULTS) as $key => $value) {
            Setting::set($key, $value);
        }

        Notification::make()->title('Ajustes guardados')->success()->send();
    }

    private function int(string $name, string $label, int $min, int $max, string $unit, string $help): TextInput
    {
        return TextInput::make($name)->label($label)->required()->integer()
            ->minValue($min)->maxValue($max)->suffix($unit ?: null)
            ->helperText("{$help} Entre {$min} y {$max}".($unit ? " {$unit}" : '').'.');
    }
}
