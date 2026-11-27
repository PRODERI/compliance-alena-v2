<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        FilamentTimezone::set(config('compliance.display_timezone'));

        Gate::before(fn (User $user): ?bool => $user->checkPermissionTo(Permission::Root->value) ? true : null);
    }
}
