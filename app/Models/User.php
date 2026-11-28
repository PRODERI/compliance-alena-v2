<?php

namespace App\Models;

use App\Enums\Permission;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use SensitiveParameter;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property array<string>|null $app_authentication_recovery_codes
 */
#[Fillable(['company_id', 'name', 'lastname', 'email', 'password', 'profile_photo_path', 'is_active', 'can_view_all_actas'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, HasUuids, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'can_view_all_actas' => 'boolean',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /** @return ?array<string> */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /** @param  ?array<string>  $codes */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }

    public function hasAnyPermissionOf(Permission ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->checkPermissionTo($permission->value)) {
                return true;
            }
        }

        return false;
    }

    /** Gestiona usuarios de cualquier empresa, incluida la propia (root o root.user.*). */
    /** Equipo interno: su empresa es la propia. Los usuarios de cliente se gestionan desde su cliente. */
    public function isStaff(): bool
    {
        return (bool) $this->loadMissing('company')->company?->is_internal;
    }

    public function managesAllUsers(): bool
    {
        return $this->hasAnyPermissionOf(Permission::Root, Permission::RootUserIndex, Permission::RootUserCreate, Permission::RootUserEdit);
    }

    /**
     * Empresas cuyos usuarios puede gestionar, según sus permisos de alcance (null = todas):
     * root.user.* todas; scope.assigned_companies sus empresas asignadas; operador.client.* las empresas
     * cliente; users.* la propia.
     *
     * @return list<string>|null
     */
    public function managedCompanyIds(): ?array
    {
        if ($this->managesAllUsers()) {
            return null;
        }

        if ($this->checkPermissionTo(Permission::ScopeAssignedCompanies->value)) {
            return $this->assignedCompanies()->pluck('companies.id')->all();
        }

        if ($this->hasAnyPermissionOf(Permission::ClientIndex, Permission::ClientCreate, Permission::ClientEdit)) {
            return Company::query()->where('is_internal', false)->pluck('id')->all();
        }

        if ($this->hasAnyPermissionOf(Permission::UsersIndex, Permission::UsersCreate, Permission::UsersEdit)) {
            return [$this->company_id];
        }

        return [];
    }

    public function managesCompany(?string $companyId): bool
    {
        $ids = $this->managedCompanyIds();

        return $ids === null || in_array($companyId, $ids, true);
    }

    /**
     * Roles que puede asignar: root, cualquiera; root.user.*, cualquiera sin el permiso root; los demás,
     * solo los marcados como "de cliente" (is_client_role, editable en Roles).
     *
     * @return Collection<int, Role>
     */
    public function assignableRoles(): Collection
    {
        $roles = Role::query()->with('permissions')->orderBy('name')->get();

        if ($this->checkPermissionTo(Permission::Root->value)) {
            return $roles;
        }

        if ($this->managesAllUsers()) {
            return $roles->reject(fn (Role $role) => $role->permissions->contains('name', Permission::Root->value))->values();
        }

        return $roles->where('is_client_role', true)->values();
    }

    /**
     * Roles que puede asignar a un usuario de esa empresa: en la empresa propia solo roles internos; en un cliente,
     * solo roles de cliente (is_client_role).
     *
     * @return Collection<int, Role>
     */
    public function assignableRolesFor(?Company $company): Collection
    {
        if ($company === null) {
            return $this->assignableRoles();
        }

        return $this->assignableRoles()->filter(fn (Role $role) => $role->is_client_role === ! $company->is_internal)->values();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    public function getFilamentName(): string
    {
        return $this->fullName();
    }

    public function fullName(): string
    {
        return trim($this->name.' '.$this->lastname);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasOne<Profile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * Empresas asignadas al Oficial de Cumplimiento.
     *
     * @return BelongsToMany<Company, $this>
     */
    public function assignedCompanies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class);
    }

    /** @return HasMany<UserCounterparty, $this> */
    public function counterparties(): HasMany
    {
        return $this->hasMany(UserCounterparty::class);
    }

    /** @return HasMany<ServiceRequest, $this> */
    public function serviceRequests(): HasMany
    {
        return $this->hasMany(ServiceRequest::class);
    }

    /** @return HasMany<MeetingDocument, $this> */
    public function meetingDocuments(): HasMany
    {
        return $this->hasMany(MeetingDocument::class);
    }
}
