<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\Support\CannedResponse;
use App\Models\Support\Category;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Policies\Support\SupportSettingsPolicy;
use App\Policies\Support\TicketPolicy;
use App\Services\ClientViews\ClientViewSync;
use App\Services\Support\TeamInboxCounts;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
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

        Gate::before(fn (User $user): ?bool => $user->checkPermissionTo(Permission::Root->value) ? true : null);

        // Vistas por cliente (P12): una migración puede cambiar las tablas en que se basan; se recrean al final.
        Event::listen(function (MigrationsEnded $event): void {
            if ($event->method === 'up' && config('client_views.sync_after_migrate') && Schema::hasTable('client_data_views')) {
                app(ClientViewSync::class)->sync();
            }
        });

        $this->hardening();
    }

    /** Endurecimiento (P9): HTTPS, límites de intentos y contraseñas, según config/security.php. */
    private function hardening(): void
    {
        if (config('security.force_https')) {
            URL::forceHttps();
        }

        $perMinute = fn (string $key) => Limit::perMinute((int) config("security.rate_limits.{$key}"));
        RateLimiter::for('meeting-signature-view', fn (Request $request) => $perMinute('meeting_signature_view')->by((string) $request->ip()));
        RateLimiter::for('meeting-signature-submit', fn (Request $request) => $perMinute('meeting_signature_submit')->by((string) $request->ip()));
        RateLimiter::for('ai-webhook', fn (Request $request) => $perMinute('ai_webhook')->by((string) $request->ip()));
        RateLimiter::for('downloads', fn (Request $request) => $perMinute('downloads')->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        Password::defaults(fn () => Password::min((int) config('security.password_min_length'))->letters()->numbers());
    }
}
