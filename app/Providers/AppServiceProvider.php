<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\Support\CannedResponse;
use App\Models\Support\Category;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Policies\Support\SupportSettingsPolicy;
use App\Policies\Support\TicketPolicy;
use App\Services\Support\TeamInboxCounts;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
    }
}
