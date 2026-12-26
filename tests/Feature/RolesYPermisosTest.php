<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RolesYPermisosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);

        Route::middleware('can:ver')->get('/_test/ver', fn () => 'ok');
        Route::middleware('can:editar')->get('/_test/editar', fn () => 'ok');
        Route::middleware('rol:administrador')->get('/_test/admin', fn () => 'ok');
    }

    public function test_administrador_puede_ver_y_editar(): void
    {
        $admin = User::factory()->administrador()->create();

        $this->assertTrue($admin->esAdministrador());
        $this->assertTrue($admin->can('ver'));
        $this->assertTrue($admin->can('editar'));

        $this->actingAs($admin)->get('/_test/ver')->assertOk();
        $this->actingAs($admin)->get('/_test/editar')->assertOk();
        $this->actingAs($admin)->get('/_test/admin')->assertOk();
    }

    public function test_maestro_solo_puede_ver(): void
    {
        $maestro = User::factory()->maestro()->create();

        $this->assertTrue($maestro->esMaestro());
        $this->assertTrue($maestro->can('ver'));
        $this->assertFalse($maestro->can('editar'));

        $this->actingAs($maestro)->get('/_test/ver')->assertOk();
        $this->actingAs($maestro)->get('/_test/editar')->assertForbidden();
        $this->actingAs($maestro)->get('/_test/admin')->assertForbidden();
    }

    public function test_usuario_sin_rol_no_tiene_permisos(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->can('ver'));
        $this->assertFalse($user->can('editar'));

        $this->actingAs($user)->get('/_test/ver')->assertForbidden();
    }

    public function test_rol_id_no_se_puede_asignar_en_masa(): void
    {
        $admin = Rol::where('nombre', Rol::ADMINISTRADOR)->firstOrFail();

        $user = User::create([
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => 'secreto-123',
            'rol_id' => $admin->id,
        ]);

        $this->assertNull($user->fresh()->rol_id);
        $this->assertFalse($user->fresh()->esAdministrador());
    }

    public function test_rol_se_asigna_de_forma_explicita(): void
    {
        $user = User::factory()->create();
        $maestro = Rol::where('nombre', Rol::MAESTRO)->firstOrFail();

        $user->rol()->associate($maestro)->save();

        $this->assertTrue($user->fresh()->esMaestro());
    }
}
