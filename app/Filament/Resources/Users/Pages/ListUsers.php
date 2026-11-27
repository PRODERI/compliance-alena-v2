<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\CreatesFromTable;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quien gestiona todas las empresas ve aquí solo al equipo interno: los usuarios de cada cliente están en
 * Clientes → Ver usuarios. Quien gestiona solo algunas empresas (Admin de cliente, Oficial) ve las suyas.
 */
class ListUsers extends ListRecords
{
    use CreatesFromTable {
        table as tableWithCreateActions;
    }

    protected static string $resource = UserResource::class;

    public function table(Table $table): Table
    {
        return $this->tableWithCreateActions($table)->modifyQueryUsing(fn (Builder $query) => $query->when(
            $this->showsOnlyStaff(),
            fn (Builder $query) => $query->whereDoesntHave('company', fn (Builder $company) => $company->where('is_internal', false)),
        ));
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->showsOnlyStaff() ? __('ui.pages.users_staff') : __('ui.pages.users');
    }

    private function showsOnlyStaff(): bool
    {
        /** @var User $user */
        $user = auth()->user();

        return $user->managedCompanyIds() === null;
    }

    protected function tableCreateActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
