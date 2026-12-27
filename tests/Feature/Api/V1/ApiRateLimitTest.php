<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiRateLimitTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        config(['biblioteca.rate_limit.api_per_minute' => 3]);
    }

    public function test_authenticated_requests_are_limited_per_user(): void
    {
        Sanctum::actingAs(User::factory()->withRole(RoleName::Reader)->create());

        for ($i = 0; $i < 3; $i++) {
            $this->getJson('/api/v1/pieces')->assertOk()->assertHeader('X-RateLimit-Limit', '3');
        }

        $this->getJson('/api/v1/pieces')->assertTooManyRequests()->assertHeader('Retry-After');

        // El límite es por usuario: otra cuenta desde la misma IP no se ve afectada.
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::factory()->withRole(RoleName::Reader)->create());
        $this->getJson('/api/v1/pieces')->assertOk();
    }

    public function test_limit_window_resets_after_a_minute(): void
    {
        Sanctum::actingAs(User::factory()->withRole(RoleName::Reader)->create());

        for ($i = 0; $i < 3; $i++) {
            $this->getJson('/api/v1/genres')->assertOk();
        }
        $this->getJson('/api/v1/genres')->assertTooManyRequests();

        $this->travel(61)->seconds();
        $this->getJson('/api/v1/genres')->assertOk();
    }

    public function test_anonymous_requests_to_public_routes_are_limited_by_ip(): void
    {
        // Emails distintos: el limitador propio de login (email + IP) no llega a actuar.
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => "anonimo{$i}@example.com", 'password' => 'x'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'anonimo9@example.com', 'password' => 'x'])
            ->assertTooManyRequests();
    }
}
