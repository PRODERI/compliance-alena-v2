<?php

namespace App\Actions\Users;

use App\Enums\Permission;
use App\Mail\Users\Welcome;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Crea o actualiza un usuario con su perfil, rol, contrapartes y empresas asignadas (v1:
 * CreateusersLivewire, ClientsUsersCreateLivewire, Administrator\CreateUserLivewire).
 *
 * Diferencias con v1 a propósito: el correo de bienvenida lleva un enlace para crear la contraseña en vez
 * de la contraseña en texto plano; los roles y las empresas permitidos salen de los permisos del que crea
 * (User::assignableRoles, User::managedCompanyIds); los nombres se guardan en mayúsculas sin borrar tildes ni la ñ.
 */
class SaveUser
{
    /**
     * Datos del formulario: name, lastname, email, company_id, is_active, can_view_all_actas, role_id,
     * profile (department, workstation, mobile), counterparties y assigned_companies.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, array $data, ?User $user = null): User
    {
        $role = Role::query()->findOrFail($data['role_id']);

        if (! $actor->assignableRoles()->contains('id', $role->id)) {
            throw new AuthorizationException('No puede asignar ese rol.');
        }

        $companyId = $data['company_id'] ?? $user->company_id ?? $actor->company_id;

        if (! $actor->managesCompany($companyId)) {
            throw new AuthorizationException('No puede gestionar usuarios de esa empresa.');
        }

        if (! $actor->assignableRolesFor(Company::query()->find($companyId))->contains('id', $role->id)) {
            throw ValidationException::withMessages(['role_id' => 'Ese rol no corresponde a la empresa: los usuarios de un cliente llevan roles de cliente y los del equipo interno, roles internos.']);
        }

        $isNew = $user === null;

        $user = DB::transaction(function () use ($data, $user, $role, $companyId) {
            $user ??= new User(['password' => Str::password(32)]);

            $user->fill([
                'company_id' => $companyId,
                'name' => mb_strtoupper(trim($data['name'])),
                'lastname' => mb_strtoupper(trim($data['lastname'])),
                'email' => mb_strtolower(trim($data['email'])),
                'is_active' => $data['is_active'] ?? true,
                'can_view_all_actas' => $data['can_view_all_actas'] ?? false,
            ])->save();

            $user->profile()->updateOrCreate([], array_map(
                fn ($value) => is_string($value) ? mb_strtoupper(trim($value)) : $value,
                array_intersect_key($data['profile'] ?? [], array_flip(['workstation', 'department', 'mobile'])),
            ));

            $user->syncRoles([$role]);

            $grants = $role->permissions->pluck('name');

            $counterparties = $grants->contains(Permission::ServiceRequests->value) ? array_values(array_unique($data['counterparties'] ?? [])) : [];
            $user->counterparties()->whereNotIn('counterparty', $counterparties)->delete();
            foreach ($counterparties as $counterparty) {
                $user->counterparties()->firstOrCreate(['counterparty' => $counterparty]);
            }

            $user->assignedCompanies()->sync(
                $grants->contains(Permission::ScopeAssignedCompanies->value) ? ($data['assigned_companies'] ?? []) : [],
            );

            return $user;
        });

        if ($isNew) {
            Mail::to($user)->queue(new Welcome($user, Password::broker()->createToken($user)));
        }

        return $user;
    }
}
