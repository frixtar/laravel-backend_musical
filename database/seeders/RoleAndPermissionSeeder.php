<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Crea roles y permisos en las tablas Spatie definidas por Liquibase.
 * Es idempotente: se puede ejecutar varias veces sin duplicar registros.
 */
class RoleAndPermissionSeeder extends Seeder
{
    private const GUARD = 'web';

    public function run(PermissionRegistrar $registrar): void
    {
        $registrar->forgetCachedPermissions();

        foreach (PermissionName::cases() as $permission) {
            Permission::findOrCreate($permission->value, self::GUARD);
        }

        foreach (RoleName::cases() as $roleName) {
            $permissionNames = array_map(
                static fn (PermissionName $permission): string => $permission->value,
                $roleName->permissions(),
            );

            Role::findOrCreate($roleName->value, self::GUARD)->syncPermissions($permissionNames);
        }

        $registrar->forgetCachedPermissions();
    }
}
