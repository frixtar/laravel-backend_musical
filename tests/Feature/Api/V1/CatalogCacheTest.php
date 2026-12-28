<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Genre;
use App\Models\Instrument;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogCacheTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        // Store que serializa, como Redis o database: valida que lo cacheado sobrevive a serialize().
        config([
            'cache.stores.serialized_array' => ['driver' => 'array', 'serialize' => true],
            'cache.default' => 'serialized_array',
        ]);
        Sanctum::actingAs(User::factory()->withRole(RoleName::Librarian)->create());
    }

    /**
     * @return list<string>
     */
    private function names(string $uri): array
    {
        return array_column($this->getJson($uri)->assertOk()->json('data'), 'name');
    }

    /**
     * Regresión: el paginador cacheado no reutiliza el Host de quien llenó la caché.
     */
    public function test_cached_listing_links_use_each_callers_own_host(): void
    {
        // URL absoluta también para el segundo usuario: el cliente de test resuelve
        // las rutas relativas con url(), que conserva el Host de la petición anterior.
        $origin = 'http://localhost';

        foreach (['tags', 'genres', 'instruments'] as $catalog) {
            $this->getJson("http://otro-host.invalid/api/v1/{$catalog}?search=khost&per_page=1")
                ->assertOk()
                ->assertJsonPath('meta.path', "http://otro-host.invalid/api/v1/{$catalog}");

            $response = $this->getJson("{$origin}/api/v1/{$catalog}?search=khost&per_page=1")
                ->assertOk()
                ->assertJsonPath('meta.path', "{$origin}/api/v1/{$catalog}")
                ->assertJsonPath('links.first', "{$origin}/api/v1/{$catalog}?search=khost&per_page=1&page=1");
            $this->assertStringNotContainsString('otro-host.invalid', (string) $response->getContent());
        }
    }

    /**
     * Regresión: con el store database, las filas caducadas que nadie vuelve a leer
     * (claves de una versión invalidada, búsquedas sueltas) se purgan.
     */
    public function test_prune_command_deletes_only_expired_database_cache_rows(): void
    {
        config(['cache.default' => 'database']);
        $prefix = Cache::getStore()->getPrefix();
        Cache::put('kprune:caducada', 'x', 60);
        Cache::put('kprune:viva', 'x', 3600);

        $this->travel(120)->seconds();
        $this->artisan('catalog:prune-cache')->assertSuccessful();

        $keys = DB::table('cache')->where('key', 'like', $prefix.'kprune:%')->pluck('key')->all();
        $this->assertSame([$prefix.'kprune:viva'], $keys);
    }

    public function test_tag_listing_is_cached_and_invalidated_on_create(): void
    {
        Tag::create(['name' => 'Kcache Uno', 'slug' => 'kcache-uno']);
        $this->assertSame(['Kcache Uno'], $this->names('/api/v1/tags?search=kcache'));

        // Inserción por SQL directo: sin eventos, la caché sigue sirviendo el listado anterior.
        DB::table('tags')->insert(['name' => 'Kcache Dos', 'slug' => 'kcache-dos']);
        $this->assertSame(['Kcache Uno'], $this->names('/api/v1/tags?search=kcache'));

        // Alta por la API (modelo): invalida y el siguiente listado consulta la BD.
        $this->postJson('/api/v1/tags', ['name' => 'Kcache Tres'])->assertCreated();
        $this->assertSame(['Kcache Dos', 'Kcache Tres', 'Kcache Uno'], $this->names('/api/v1/tags?search=kcache'));
    }

    public function test_cache_keys_depend_on_parameters(): void
    {
        Instrument::create(['name' => 'Kcache Arpa']);
        Instrument::create(['name' => 'Kcache Bandoneón']);

        $this->assertSame(['Kcache Arpa', 'Kcache Bandoneón'], $this->names('/api/v1/instruments?search=kcache'));
        $this->assertSame(['Kcache Bandoneón'], $this->names('/api/v1/instruments?search=kcache%20band'));
        $this->getJson('/api/v1/instruments?search=kcache&per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Kcache Bandoneón')
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_update_and_delete_invalidate_genres(): void
    {
        $parent = Genre::create(['name' => 'Kcache Padre', 'slug' => 'kcache-padre']);
        $child = Genre::create(['name' => 'Kcache Hijo', 'slug' => 'kcache-hijo', 'parent_id' => $parent->id]);

        $this->getJson('/api/v1/genres?search=kcache%20hijo')
            ->assertOk()
            ->assertJsonPath('data.0.parent.name', 'Kcache Padre');

        $parent->update(['name' => 'Kcache Padre Renombrado']);
        $this->getJson('/api/v1/genres?search=kcache%20hijo')
            ->assertOk()
            ->assertJsonPath('data.0.parent.name', 'Kcache Padre Renombrado');

        $child->delete();
        $this->assertSame([], $this->names('/api/v1/genres?search=kcache%20hijo'));
    }

    public function test_catalogs_are_cached_independently(): void
    {
        Tag::create(['name' => 'Kcache Indep', 'slug' => 'kcache-indep']);
        Instrument::create(['name' => 'Kcache Indep']);
        $this->names('/api/v1/tags?search=kcache');
        $this->names('/api/v1/instruments?search=kcache');

        DB::table('tags')->insert(['name' => 'Kcache Indep Sql', 'slug' => 'kcache-indep-sql']);
        Instrument::create(['name' => 'Kcache Indep Nuevo']);

        // Modificar instrumentos no invalida etiquetas, y viceversa.
        $this->assertSame(['Kcache Indep'], $this->names('/api/v1/tags?search=kcache'));
        $this->assertSame(['Kcache Indep', 'Kcache Indep Nuevo'], $this->names('/api/v1/instruments?search=kcache'));
    }
}
