<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Da de alta una cuenta desde la administración. A diferencia del registro
 * público, no emite token: el administrador no inicia sesión como el usuario.
 */
final class CreateUserAction
{
    /**
     * @param  list<RoleName>  $roles
     */
    public function execute(string $name, string $email, string $password, array $roles, bool $active): User
    {
        return DB::transaction(function () use ($name, $email, $password, $roles, $active): User {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            // is_active no es asignable en masa: se fija de forma explícita.
            $user->is_active = $active;
            $user->save();

            $user->syncRoles(array_map(static fn (RoleName $role): string => $role->value, $roles));

            return $user;
        });
    }
}
