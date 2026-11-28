<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\ServiceRequest;
use App\Models\Support\CannedResponse;
use App\Models\Support\Category;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Policies\Support\SupportSettingsPolicy;
use App\Policies\Support\TicketPolicy;
use App\Services\Support\TeamInboxCounts;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una instancia por petición: los contadores de la navegación de soporte se calculan una sola vez.
        $this->app->scoped(TeamInboxCounts::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        FilamentTimezone::set(config('compliance.display_timezone'));

        Gate::policy(Ticket::class, TicketPolicy::class);
        Gate::policy(Category::class, SupportSettingsPolicy::class);
        Gate::policy(CannedResponse::class, SupportSettingsPolicy::class);

        // El Root tiene todos los permisos, pero las reglas de estado de una solicitud concreta (solo se toma si
        // está pendiente, solo se corrige si está pendiente o rechazada...) valen también para él: las decide
        // ServiceRequestPolicy.
        Gate::before(fn (User $user, string $ability, array $arguments): ?bool => ! (($arguments[0] ?? null) instanceof ServiceRequest)
            && $user->checkPermissionTo(Permission::Root->value) ? true : null);

        $this->hardening();
    }

    /** Endurecimiento (P9): HTTPS, límites de intentos y contraseñas, según config/security.php. */
    private function hardening(): void
    {
        // En producción el modo debug mostraría rutas, consultas y variables a cualquier visitante si algo falla.
        // Si quedó activo por error en el .env, se apaga y queda una alerta en el log.
        if ($this->app->isProduction() && config('app.debug')) {
            config(['app.debug' => false]);
            Log::critical('APP_DEBUG estaba activo en producción; se desactivó. Corrija el .env (APP_DEBUG=false).');
        }

        if (config('security.force_https')) {
            URL::forceHttps();
        }

        $perMinute = fn (string $key) => Limit::perMinute((int) config("security.rate_limits.{$key}"));
        RateLimiter::for('meeting-signature-view', fn (Request $request) => $perMinute('meeting_signature_view')->by((string) $request->ip()));
        RateLimiter::for('meeting-signature-submit', fn (Request $request) => $perMinute('meeting_signature_submit')->by((string) $request->ip()));
        RateLimiter::for('concept-verify', fn (Request $request) => $perMinute('concept_verify')->by((string) $request->ip()));
        RateLimiter::for('ai-webhook', fn (Request $request) => $perMinute('ai_webhook')->by((string) $request->ip()));
        RateLimiter::for('downloads', fn (Request $request) => $perMinute('downloads')->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        Password::defaults(fn () => Password::min((int) config('security.password_min_length'))->letters()->numbers());
    }
}
