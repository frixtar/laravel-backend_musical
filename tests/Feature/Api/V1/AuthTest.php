<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_register_creates_reader_and_returns_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ana Pérez',
            'email' => 'Ana@Example.com',
            'password' => 'secreta123',
            'password_confirmation' => 'secreta123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'ana@example.com')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.roles', ['reader'])
            ->assertJsonPath('data.permissions', ['piece:view'])
            ->assertJsonPath('meta.token_type', 'Bearer')
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'created_at'], 'meta' => ['token']]);

        $this->assertDatabaseHas('users', ['email' => 'ana@example.com', 'is_active' => true]);
    }

    public function test_register_ignores_privilege_fields(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => 'secreta123',
            'password_confirmation' => 'secreta123',
            'is_active' => false,
            'roles' => ['admin'],
        ])->assertCreated()->assertJsonPath('data.roles', ['reader']);

        $user = User::where('email', 'intruso@example.com')->firstOrFail();

        $this->assertTrue($user->is_active);
        $this->assertFalse($user->hasRole(RoleName::Admin->value));
    }

    public function test_register_validates_input(): void
    {
        User::factory()->create(['email' => 'repetido@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'name' => '',
            'email' => 'repetido@example.com',
            'password' => 'corta',
            'password_confirmation' => 'otra',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_login_returns_token_with_roles_and_permissions(): void
    {
        User::factory()->withRole(RoleName::Librarian)->create(['email' => 'bibliotecaria@example.com']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'bibliotecaria@example.com',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.roles', ['librarian'])
            ->assertJsonCount(7, 'data.permissions')
            ->assertJsonPath('meta.token_type', 'Bearer');
    }

    public function test_login_rejects_wrong_password(): void
    {
        User::factory()->create(['email' => 'usuario@example.com']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'usuario@example.com',
            'password' => 'incorrecta',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_login_rejects_inactive_user(): void
    {
        User::factory()->inactive()->create(['email' => 'inactivo@example.com']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'inactivo@example.com',
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['email' => 'limite@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'limite@example.com', 'password' => 'mal'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'limite@example.com', 'password' => 'mal'])
            ->assertTooManyRequests();
    }

    public function test_register_is_rate_limited(): void
    {
        $payload = ['name' => 'Sin contraseña válida', 'email' => 'registro-limite@example.com', 'password' => 'corta'];

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/register', $payload)->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/register', $payload)->assertTooManyRequests();
    }

    /**
     * Regresión: ni un email nuevo ni un token propio (el registro entrega uno a
     * cualquiera) reinician el tope por IP de login + registro.
     */
    public function test_ip_budget_on_register_and_login_survives_new_emails_and_tokens(): void
    {
        config(['biblioteca.rate_limit.auth_per_ip_per_minute' => 3]);
        $token = null;

        for ($i = 1; $i <= 3; $i++) {
            $request = $token === null ? $this : $this->withToken($token);
            $token = $request->postJson('/api/v1/auth/register', $this->registration("ip{$i}@example.com"))
                ->assertCreated()
                ->json('meta.token');
            $this->app['auth']->forgetGuards();
        }

        $this->withToken($token)
            ->postJson('/api/v1/auth/register', $this->registration('ip4@example.com'))
            ->assertTooManyRequests();
        $this->withToken($token)
            ->postJson('/api/v1/auth/login', ['email' => 'ip1@example.com', 'password' => 'secreta123'])
            ->assertTooManyRequests();

        $this->assertDatabaseMissing('users', ['email' => 'ip4@example.com']);
    }

    /**
     * @return array<string, string>
     */
    private function registration(string $email): array
    {
        return ['name' => 'Usuario IP', 'email' => $email, 'password' => 'secreta123', 'password_confirmation' => 'secreta123'];
    }

    public function test_login_token_expires_after_configured_lifetime(): void
    {
        config(['sanctum.expiration' => 60]);
        $this->freezeSecond();
        User::factory()->create(['email' => 'caduca@example.com']);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'caduca@example.com',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('meta.expires_at', now()->addMinutes(60)->toIso8601String());

        $token = $response->json('meta.token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->travel(61)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_register_token_has_expiration(): void
    {
        config(['sanctum.expiration' => 120]);
        $this->freezeSecond();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Con caducidad',
            'email' => 'registro-caduca@example.com',
            'password' => 'secreta123',
            'password_confirmation' => 'secreta123',
        ])->assertCreated()
            ->assertJsonPath('meta.expires_at', now()->addMinutes(120)->toIso8601String());

        $this->assertEquals(
            now()->addMinutes(120),
            User::where('email', 'registro-caduca@example.com')->firstOrFail()->tokens()->first()?->expires_at,
        );
    }

    public function test_tokens_expire_by_default_and_expired_ones_are_pruned_daily(): void
    {
        $this->assertGreaterThan(0, config('sanctum.expiration'));

        $commands = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->command);
        $this->assertTrue($commands->contains(fn (string $command): bool => str_contains($command, 'sanctum:prune-expired')));
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_me_returns_flat_roles_and_permissions(): void
    {
        $user = User::factory()->withRole(RoleName::Collaborator)->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.roles', ['collaborator'])
            ->assertJsonPath('data.permissions', [
                'piece:create',
                'piece:delete-own',
                'piece:update-own',
                'piece:view',
            ]);
    }

    public function test_inactive_user_with_valid_token_is_blocked(): void
    {
        $user = User::factory()->withRole(RoleName::Reader)->create();
        $token = $user->createToken('test')->plainTextToken;
        $user->forceFill(['is_active' => false])->save();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertForbidden();
    }

    public function test_logout_revokes_only_current_token(): void
    {
        $user = User::factory()->withRole(RoleName::Reader)->create();
        $current = $user->createToken('movil')->plainTextToken;
        $user->createToken('web');

        $this->withToken($current)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertSame(['web'], $user->tokens()->pluck('name')->all());

        $this->app['auth']->forgetGuards();

        $this->withToken($current)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
