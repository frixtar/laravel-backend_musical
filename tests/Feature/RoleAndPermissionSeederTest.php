<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleAndPermissionSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_creates_all_roles_and_permissions(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);

        $this->assertEqualsCanonicalizing(
            array_map(static fn (RoleName $r): string => $r->value, RoleName::cases()),
            Role::pluck('name')->all(),
        );
        $this->assertEqualsCanonicalizing(
            array_map(static fn (PermissionName $p): string => $p->value, PermissionName::cases()),
            Permission::pluck('name')->all(),
        );
    }

    public function test_role_permission_matrix(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);

        $this->assertSame(['piece:view'], $this->permissionsOf(RoleName::Reader));
        $this->assertSame(
            ['piece:create', 'piece:delete-own', 'piece:update-own', 'piece:view'],
            $this->permissionsOf(RoleName::Collaborator),
        );
        $this->assertNotContains('user:manage', $this->permissionsOf(RoleName::Librarian));
        $this->assertContains('piece:approve', $this->permissionsOf(RoleName::Librarian));
        $this->assertCount(count(PermissionName::cases()), $this->permissionsOf(RoleName::Admin));
    }

    public function test_is_idempotent(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(RoleAndPermissionSeeder::class);

        $this->assertSame(count(RoleName::cases()), Role::count());
        $this->assertSame(count(PermissionName::cases()), Permission::count());
    }

    /**
     * @return list<string>
     */
    private function permissionsOf(RoleName $role): array
    {
        return Role::findByName($role->value, 'web')->permissions->pluck('name')->sort()->values()->all();
    }
}
