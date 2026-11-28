<?php

namespace App\Models;

use App\Enums\Permission;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['identification_type', 'nit', 'name', 'email', 'phone', 'address', 'country', 'city', 'billing_time', 'payment_days', 'contract', 'is_active', 'is_internal', 'concept_signer_id'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_internal' => 'boolean',
        ];
    }

    /**
     * Empresas cliente que el usuario puede ver: con scope.assigned_companies solo las asignadas; con root
     * también la empresa propia; el resto, todas las empresas cliente.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        self::constrainToVisible($query, $user);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function constrainToVisible(Builder $query, User $user): Builder
    {
        if ($user->checkPermissionTo(Permission::Root->value)) {
            return $query;
        }

        $query->where('is_internal', false);

        if ($user->checkPermissionTo(Permission::ScopeAssignedCompanies->value)) {
            $query->whereIn('id', $user->assignedCompanies()->select('companies.id'));
        }

        return $query;
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<CompanyService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(CompanyService::class);
    }

    /**
     * Oficiales de cumplimiento asignados a la empresa.
     *
     * @return BelongsToMany<User, $this>
     */
    public function complianceOfficers(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * Oficial que firma los conceptos de la empresa.
     *
     * @return BelongsTo<User, $this>
     */
    public function conceptSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'concept_signer_id');
    }
}
