<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reemplaza los roles de un usuario. Impide quedarse sin administradores:
 * nadie puede quitarse su propio rol admin ni quitárselo al último admin activo.
 */
final class SyncUserRolesAction
{
    public function __construct(private readonly EnsureAnotherActiveAdmin $ensureAnotherActiveAdmin) {}

    /**
     * @param  list<RoleName>  $roles
     *
     * @throws ValidationException
     */
    public function execute(User $target, array $roles, User $actor): User
    {
        $keepsAdmin = in_array(RoleName::Admin, $roles, true);

        if (! $keepsAdmin && $target->is($actor) && $target->hasRole(RoleName::Admin->value)) {
            throw ValidationException::withMessages([
                'roles' => 'No puedes quitarte tu propio rol de administrador.',
            ]);
        }

        return DB::transaction(function () use ($target, $roles, $keepsAdmin): User {
            // Se decide con el estado releído bajo el candado, no con el modelo de la ruta.
            $this->ensureAnotherActiveAdmin->lock($target);

            if (! $keepsAdmin && $target->hasRole(RoleName::Admin->value)) {
                $this->ensureAnotherActiveAdmin->check(
                    $target,
                    'roles',
                    'No se puede quitar el rol de administrador al último administrador activo.',
                );
            }

            $target->syncRoles(array_map(static fn (RoleName $role): string => $role->value, $roles));

            return $target;
        });
    }
}
