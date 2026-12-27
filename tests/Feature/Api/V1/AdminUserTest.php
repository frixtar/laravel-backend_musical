<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->admin = User::factory()->withRole(RoleName::Admin)->create(['name' => 'Admin Zeta']);
        Sanctum::actingAs($this->admin);
    }

    public function test_lists_users_paginated_with_filters(): void
    {
        User::factory()->withRole(RoleName::Reader)->create(['name' => 'Lectora Zeta', 'email' => 'lectora.zeta@example.com']);
        User::factory()->inactive()->withRole(RoleName::Collaborator)->create(['name' => 'Colab Zeta']);

        $this->getJson('/api/v1/admin/users?search=zeta&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonStructure(['data' => [['id', 'name', 'email', 'is_active', 'roles', 'permissions']], 'links', 'meta']);

        $this->getJson('/api/v1/admin/users?search=zeta&role=reader')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'lectora.zeta@example.com')
            ->assertJsonPath('data.0.roles', ['reader']);

        $this->getJson('/api/v1/admin/users?search=zeta&is_active=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Colab Zeta');

        $this->getJson('/api/v1/admin/users?role=superuser')->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_listing_query_count_does_not_grow_with_users(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/admin/users?per_page=100')->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        // assignRole vacía la caché de permisos de Spatie: una petición previa la
        // recarga para que solo se compare el coste por usuario del listado.
        User::factory()->withRole(RoleName::Librarian)->create();
        $count();
        $before = $count();

        User::factory()->count(5)->withRole(RoleName::Collaborator)->create();
        $count();

        $this->assertSame($before, $count());
    }

    public function test_deactivating_revokes_tokens_and_blocks_access(): void
    {
        $user = User::factory()->withRole(RoleName::Collaborator)->create();
        $token = $user->createToken('web')->plainTextToken;

        $this->patchJson("/api/v1/admin/users/{$user->id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/admin/users/{$user->id}/status", ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
    }

    public function test_admin_cannot_deactivate_self_and_status_is_validated(): void
    {
        $this->patchJson("/api/v1/admin/users/{$this->admin->id}/status", ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');
        $this->patchJson("/api/v1/admin/users/{$this->admin->id}/status", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->assertTrue($this->admin->fresh()->is_active);
        $this->patchJson('/api/v1/admin/users/999999999/status', ['is_active' => true])->assertNotFound();
    }

    public function test_updates_roles_and_effective_permissions(): void
    {
        $user = User::factory()->withRole(RoleName::Reader)->create();

        $this->putJson("/api/v1/admin/users/{$user->id}/roles", ['roles' => ['librarian']])
            ->assertOk()
            ->assertJsonPath('data.roles', ['librarian'])
            ->assertJsonPath('data.permissions', fn (array $permissions): bool => in_array(PermissionName::PieceApprove->value, $permissions, true));

        $this->assertTrue($user->fresh()->hasRole(RoleName::Librarian->value));
        $this->assertFalse($user->fresh()->hasRole(RoleName::Reader->value));

        $this->putJson("/api/v1/admin/users/{$user->id}/roles", ['roles' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('roles');
        $this->putJson("/api/v1/admin/users/{$user->id}/roles", ['roles' => ['root', 'reader', 'reader']])
            ->assertUnprocessable()->assertJsonValidationErrors(['roles.0', 'roles.1']);
    }

    public function test_admin_role_cannot_be_lost_by_self_or_last_admin(): void
    {
        $this->putJson("/api/v1/admin/users/{$this->admin->id}/roles", ['roles' => ['reader']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('roles');

        $otherAdmin = User::factory()->withRole(RoleName::Admin)->create();
        $this->putJson("/api/v1/admin/users/{$otherAdmin->id}/roles", ['roles' => ['librarian']])
            ->assertOk()
            ->assertJsonPath('data.roles', ['librarian']);

        // Un gestor con user:manage directo (sin rol admin) no puede dejar el sistema sin administradores.
        $manager = User::factory()->create();
        $manager->givePermissionTo(PermissionName::UserManage->value);
        Sanctum::actingAs($manager);

        DB::table('model_has_roles')
            ->where('role_id', DB::table('roles')->where('name', RoleName::Admin->value)->value('id'))
            ->where('model_id', '!=', $this->admin->id)
            ->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->putJson("/api/v1/admin/users/{$this->admin->id}/roles", ['roles' => ['reader']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('roles');
        $this->assertTrue($this->admin->fresh()->hasRole(RoleName::Admin->value));
    }
}
