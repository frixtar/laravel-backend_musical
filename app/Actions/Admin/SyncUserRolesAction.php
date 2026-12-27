<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reemplaza los roles de un usuario. Impide quedarse sin administradores:
 * nadie puede quitarse su propio rol admin ni quitárselo al último admin.
 */
final class SyncUserRolesAction
{
    /**
     * @param  list<RoleName>  $roles
     *
     * @throws ValidationException
     */
    public function execute(User $target, array $roles, User $actor): User
    {
        $removesAdmin = $target->hasRole(RoleName::Admin->value)
            && ! in_array(RoleName::Admin, $roles, true);

        if ($removesAdmin && $target->is($actor)) {
            throw ValidationException::withMessages([
                'roles' => 'No puedes quitarte tu propio rol de administrador.',
            ]);
        }

        return DB::transaction(function () use ($target, $roles, $removesAdmin): User {
            if ($removesAdmin) {
                // Bloquea las filas de administradores para que dos peticiones
                // simultáneas no dejen el sistema sin ninguno.
                $admins = User::query()
                    ->whereHas('roles', fn ($query) => $query->where('name', RoleName::Admin->value))
                    ->lockForUpdate()
                    ->pluck('id');

                if ($admins->count() <= 1) {
                    throw ValidationException::withMessages([
                        'roles' => 'No se puede quitar el rol de administrador al último administrador.',
                    ]);
                }
            }

            $target->syncRoles(array_map(static fn (RoleName $role): string => $role->value, $roles));

            return $target;
        });
    }
}
