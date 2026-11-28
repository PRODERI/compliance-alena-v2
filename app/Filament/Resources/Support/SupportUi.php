<?php

namespace App\Filament\Resources\Support;

use App\Filament\Resources\Support\MyTickets\MyTicketResource;
use App\Models\Support\Category;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\TicketService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component as LivewireComponent;

/** Piezas compartidas por "Mis tickets" y la bandeja del equipo. */
final class SupportUi
{
    public static function actor(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }

    /**
     * Ejecuta una operación de los servicios de soporte y muestra el resultado. Los servicios validan las
     * reglas de negocio con DomainException (mensajes aptos para el usuario) y autorizan con la política.
     */
    public static function run(Closure $operation, string $success): bool
    {
        try {
            $operation();
        } catch (\DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return false;
        } catch (AuthorizationException) {
            Notification::make()->title(__('support.not_allowed'))->danger()->send();

            return false;
        }

        Notification::make()->title($success)->success()->send();

        return true;
    }

    /** Límite por usuario y hora (config/support.php). Devuelve false y avisa si se superó. */
    public static function withinHourlyLimit(string $kind, string $configKey, string $messageKey): bool
    {
        $limit = (int) config("support.{$configKey}");
        if (RateLimiter::hit("support-{$kind}:".self::actor()->getKey(), 3600) <= $limit) {
            return true;
        }

        Notification::make()->title(__("support.{$messageKey}", ['limit' => $limit]))->danger()->send();

        return false;
    }

    public static function attachments(string $name = 'files'): FileUpload
    {
        return FileUpload::make($name)->label('Adjuntos')->multiple()->storeFiles(false)
            ->maxFiles((int) Setting::get('attachments_max_files'))
            ->maxSize((int) Setting::get('attachments_max_kb'));
    }

    /** Capturar pantalla, grabar video o usar la cámara del celular (v1: herramientas de captura). */
    public static function captureTools(): View
    {
        return View::make('filament.support.capture-tools')->columnSpanFull();
    }

    /** Al abrir el formulario se descartan capturas de una vez anterior que no se enviaron. */
    public static function resetCaptures(): Closure
    {
        return function (?Schema $schema, LivewireComponent $livewire): void {
            if (method_exists($livewire, 'pullCaptures')) {
                $livewire->pullCaptures();
            }
            $schema?->fill();
        };
    }

    /**
     * Adjuntos del formulario más las capturas tomadas en la página.
     *
     * @param  array<string, mixed>  $data
     * @return list<UploadedFile>
     */
    public static function files(array $data, ?LivewireComponent $livewire = null, string $name = 'files'): array
    {
        $files = array_values(array_filter((array) ($data[$name] ?? []), fn ($file) => $file instanceof UploadedFile));

        if ($livewire !== null && method_exists($livewire, 'pullCaptures')) {
            $files = [...$files, ...$livewire->pullCaptures()];
        }

        return $files;
    }

    /** Tarjeta de encabezado del ticket. El agente ve además solicitante, cliente, agente, prioridad y SLA. */
    public static function summary(bool $agentView): ViewEntry
    {
        return ViewEntry::make('summary')->hiddenLabel()->columnSpanFull()
            ->view('filament.support.summary')->viewData(['agentView' => $agentView]);
    }

    /** Conversación como chat a la izquierda e historial a la derecha (vistas compartidas). */
    public static function conversation(): Grid
    {
        return Grid::make(['default' => 1, 'lg' => 3])->columnSpanFull()->schema([
            ViewEntry::make('conversation')->hiddenLabel()->view('filament.support.conversation')->columnSpan(['lg' => 2]),
            Section::make()->schema([
                ViewEntry::make('history')->hiddenLabel()->view('filament.support.history'),
            ])->columnSpan(['lg' => 1]),
        ]);
    }

    /** Nuevo ticket (v1: Client/CreateTicket). Con $related, queda ligado a ese ticket cerrado. */
    public static function createTicketAction(string $name = 'create', ?Ticket $related = null): Action
    {
        return Action::make($name)
            ->label($related ? 'Crear ticket relacionado' : 'Nuevo ticket')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading($related ? "Nuevo ticket relacionado con {$related->code}" : 'Nuevo ticket')
            ->modalSubmitActionLabel('Crear ticket')
            ->schema(fn () => self::ticketForm($related))
            ->mountUsing(function (?Schema $schema, LivewireComponent $livewire) use ($related): void {
                (self::resetCaptures())($schema, $livewire);
                // Viniendo del asistente, el ticket ya trae la pregunta y la respuesta que no resolvió.
                if (! $related && session()->has('assistant.ticket_draft')) {
                    $schema?->fill((array) session()->pull('assistant.ticket_draft'));
                }
            })
            ->action(function (array $data, Action $action, LivewireComponent $livewire) use ($related) {
                if (! self::withinHourlyLimit('create', 'hourly_ticket_limit', 'hourly_tickets')) {
                    $action->halt();
                }

                $data['related_ticket_id'] = $related?->getKey() ?? ($data['related_ticket_id'] ?? null);
                $ticket = null;
                $ok = self::run(function () use ($data, $livewire, &$ticket) {
                    $ticket = app(TicketService::class)->create(self::actor(), $data, self::files($data, $livewire));
                }, 'Ticket creado correctamente');

                if (! $ok || ! $ticket instanceof Ticket) {
                    $action->halt();
                }

                $action->redirect(MyTicketResource::getUrl('view', ['record' => $ticket]));
            });
    }

    /** @return list<Component|Field> */
    private static function ticketForm(?Ticket $related): array
    {
        $relatedOptions = $related ? [] : Ticket::query()->ownedBy(self::actor())->where('status', 'closed')
            ->latest('id')->limit(50)->get(['id', 'code', 'subject'])
            ->mapWithKeys(fn (Ticket $t) => [$t->id => "{$t->code} · ".mb_strimwidth($t->subject, 0, 60, '…')])->all();

        return [
            Select::make('category_id')->label('Categoría')->required()->live()
                ->options(fn (): array => Category::active()->pluck('name', 'id')->all())
                ->afterStateUpdated(fn (Set $set) => $set('extra_data', [])),
            TextInput::make('subject')->label('Asunto')->required()->maxLength(150),
            Textarea::make('description')->label('Descripción')->required()->minLength(20)->maxLength(10000)->rows(6)
                ->helperText('Describe el problema o la solicitud con el mayor detalle posible (mínimo 20 caracteres).'),
            Section::make('Información adicional')
                ->visible(fn (Get $get): bool => self::extraFields($get('category_id')) !== [])
                ->schema(fn (Get $get): array => self::extraComponents($get('category_id'))),
            Select::make('related_ticket_id')->label('Ticket relacionado (opcional)')->placeholder('Ninguno')
                ->options($relatedOptions)->visible($relatedOptions !== [])->helperText('Solo tus tickets cerrados.'),
            self::attachments(),
            self::captureTools(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function extraFields(mixed $categoryId): array
    {
        if (! $categoryId) {
            return [];
        }

        return array_values((array) (Category::active()->find((int) $categoryId)->form_fields ?? []));
    }

    /**
     * Campos que define la categoría (configurables desde Soporte → Categorías). @return list<Field>
     *
     * @return array<mixed>
     */
    private static function extraComponents(mixed $categoryId): array
    {
        return array_map(function (array $f): Field {
            $name = 'extra_data.'.$f['key'];
            $options = array_values((array) ($f['options'] ?? []));

            $field = match ($f['type'] ?? 'text') {
                'select' => Select::make($name)->options(array_combine($options, $options)),
                'date' => DatePicker::make($name)->format('Y-m-d'),
                'number' => TextInput::make($name)->numeric(),
                'email' => TextInput::make($name)->email(),
                'textarea' => Textarea::make($name)->maxLength(2000),
                default => TextInput::make($name)->maxLength(2000),
            };

            return $field->label((string) ($f['label'] ?? $f['key']))->required(! empty($f['required']));
        }, self::extraFields($categoryId));
    }
}
