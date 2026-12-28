<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

    public function test_last_active_admin_cannot_be_deactivated(): void
    {
        $this->leaveOnlyAdmin($this->admin);
        $this->actingAsManager();

        $this->patchJson("/api/v1/admin/users/{$this->admin->id}/status", ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_an_admin_can_be_deactivated_while_another_active_admin_remains(): void
    {
        $otherAdmin = User::factory()->withRole(RoleName::Admin)->create();

        $this->patchJson("/api/v1/admin/users/{$otherAdmin->id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_inactive_admins_do_not_count_as_remaining_admins(): void
    {
        $this->leaveOnlyAdmin($this->admin);
        $inactiveAdmin = User::factory()->withRole(RoleName::Admin)->create();
        $inactiveAdmin->forceFill(['is_active' => false])->save();
        $this->actingAsManager();

        $this->putJson("/api/v1/admin/users/{$this->admin->id}/roles", ['roles' => ['reader']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('roles');
        $this->assertTrue($this->admin->fresh()->hasRole(RoleName::Admin->value));
    }

    public function test_users_without_user_manage_cannot_change_status_or_roles(): void
    {
        $target = User::factory()->withRole(RoleName::Reader)->create();
        Sanctum::actingAs(User::factory()->withRole(RoleName::Librarian)->create());

        $this->patchJson("/api/v1/admin/users/{$target->id}/status", ['is_active' => false])->assertForbidden();
        $this->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['admin']])->assertForbidden();

        $this->assertTrue($target->fresh()->is_active);
        $this->assertFalse($target->fresh()->hasRole(RoleName::Admin->value));
    }

    public function test_inactive_admin_cannot_use_admin_endpoints(): void
    {
        $this->admin->forceFill(['is_active' => false])->save();

        $this->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_admin_creates_a_user_with_roles_and_initial_password(): void
    {
        $response = $this->postJson('/api/v1/admin/users', [
            'name' => '  Nueva Bibliotecaria ',
            'email' => ' Nueva.Biblio@Example.com ',
            'password' => 'inicial123',
            'password_confirmation' => 'inicial123',
            'roles' => ['librarian', 'collaborator'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Nueva Bibliotecaria')
            ->assertJsonPath('data.email', 'nueva.biblio@example.com')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.permissions', fn (array $permissions): bool => in_array('piece:approve', $permissions, true))
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('token');

        $this->assertEqualsCanonicalizing(['librarian', 'collaborator'], $response->json('data.roles'));

        $user = User::where('email', 'nueva.biblio@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('inicial123', $user->password));
        $this->assertNotSame('inicial123', $user->getRawOriginal('password'));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_created_user_defaults_to_reader_and_can_start_inactive(): void
    {
        $this->postJson('/api/v1/admin/users', [
            'name' => 'Lector Nuevo',
            'email' => 'lector.nuevo@example.com',
            'password' => 'inicial123',
            'password_confirmation' => 'inicial123',
        ])->assertCreated()->assertJsonPath('data.roles', ['reader']);

        $this->postJson('/api/v1/admin/users', [
            'name' => 'Pendiente',
            'email' => 'pendiente@example.com',
            'password' => 'inicial123',
            'password_confirmation' => 'inicial123',
            'is_active' => false,
        ])->assertCreated()->assertJsonPath('data.is_active', false);

        $this->assertFalse(User::where('email', 'pendiente@example.com')->value('is_active'));
    }

    public function test_creating_a_user_validates_the_input(): void
    {
        User::factory()->create(['email' => 'repetido@example.com']);

        $this->postJson('/api/v1/admin/users', [
            'name' => '',
            'email' => 'REPETIDO@example.com',
            'password' => 'corta',
            'password_confirmation' => 'otra',
            'roles' => ['superuser'],
            'is_active' => 'quizá',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'roles.0', 'is_active'])
            ->assertJsonPath('errors.name.0', 'El nombre es un dato obligatorio.')
            ->assertJsonPath('errors.email.0', 'Ese correo electrónico ya está registrado.')
            ->assertJsonFragment(['roles.0' => ['El valor elegido en el rol no es válido.']])
            ->assertJsonPath('errors.is_active.0', 'El estado de la cuenta debe ser verdadero o falso.');

        $this->postJson('/api/v1/admin/users', [
            'name' => 'Sin roles',
            'email' => 'sin.roles@example.com',
            'password' => 'inicial123',
            'password_confirmation' => 'inicial123',
            'roles' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('roles');

        $this->assertDatabaseMissing('users', ['email' => 'sin.roles@example.com']);
    }

    public function test_only_user_managers_can_create_users(): void
    {
        $payload = [
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => 'inicial123',
            'password_confirmation' => 'inicial123',
        ];

        Sanctum::actingAs(User::factory()->withRole(RoleName::Librarian)->create());
        $this->postJson('/api/v1/admin/users', $payload)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/admin/users', $payload)->assertUnauthorized();

        $this->assertDatabaseMissing('users', ['email' => 'intruso@example.com']);
    }

    /**
     * Deja a $admin como único usuario con rol admin en la base de tests.
     */
    private function leaveOnlyAdmin(User $admin): void
    {
        DB::table('model_has_roles')
            ->where('role_id', DB::table('roles')->where('name', RoleName::Admin->value)->value('id'))
            ->where('model_id', '!=', $admin->id)
            ->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Gestor con user:manage directo y sin rol admin.
     */
    private function actingAsManager(): User
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(PermissionName::UserManage->value);
        Sanctum::actingAs($manager);

        return $manager;
    }
}
