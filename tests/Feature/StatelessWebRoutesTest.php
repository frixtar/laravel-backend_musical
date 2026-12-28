<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regresión: las rutas web anónimas no escriben filas en la tabla sessions.
 */
class StatelessWebRoutesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // El driver por defecto de config/session.php y .env.example.
        config(['session.driver' => 'database']);
        $this->withoutVite();
    }

    public function test_home_page_does_not_create_a_session_row(): void
    {
        $before = DB::table('sessions')->count();

        $this->get('/?'.str_repeat('a', 2000))
            ->assertOk()
            ->assertCookieMissing((string) config('session.cookie'));

        $this->assertSame($before, DB::table('sessions')->count());
    }

    public function test_sanctum_csrf_cookie_route_is_not_registered(): void
    {
        $before = DB::table('sessions')->count();

        $this->get('/sanctum/csrf-cookie')->assertNotFound();

        $this->assertSame($before, DB::table('sessions')->count());
    }
}
