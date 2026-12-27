<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Composer;
use App\Models\Genre;
use App\Models\Instrument;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function actingAsRole(RoleName $role): User
    {
        $user = User::factory()->withRole($role)->create();
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_catalogs_require_authentication(): void
    {
        foreach (['genres', 'composers', 'instruments', 'tags'] as $uri) {
            $this->getJson("/api/v1/{$uri}")->assertUnauthorized();
            $this->postJson("/api/v1/{$uri}", [])->assertUnauthorized();
        }
    }

    public function test_reader_can_list_but_not_create(): void
    {
        $this->actingAsRole(RoleName::Reader);

        foreach (['genres', 'composers', 'instruments', 'tags'] as $uri) {
            $this->getJson("/api/v1/{$uri}")->assertOk()->assertJsonStructure(['data', 'links', 'meta']);
        }

        $this->postJson('/api/v1/tags', ['name' => 'Barroco'])->assertForbidden();
        $this->postJson('/api/v1/composers', ['full_name' => 'J. S. Bach'])->assertForbidden();
    }

    public function test_collaborator_creates_genre_with_generated_slug_and_parent(): void
    {
        $this->actingAsRole(RoleName::Collaborator);
        $parent = Genre::create(['name' => 'Música de cámara zz', 'slug' => 'musica-de-camara-zz']);

        $this->postJson('/api/v1/genres', ['name' => '  Cuarteto de Cuerda ZZ ', 'parent_id' => $parent->id])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Cuarteto de Cuerda ZZ')
            ->assertJsonPath('data.slug', 'cuarteto-de-cuerda-zz')
            ->assertJsonPath('data.parent.id', $parent->id);

        $this->postJson('/api/v1/genres', ['name' => 'Cuarteto de cuerda zz'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
    }

    public function test_composer_validation_and_creation(): void
    {
        $this->actingAsRole(RoleName::Collaborator);

        $this->postJson('/api/v1/composers', ['full_name' => 'X', 'birth_year' => 1900, 'death_year' => 1850])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('death_year');

        $this->postJson('/api/v1/composers', [
            'full_name' => 'Clara Schumann ZZ',
            'birth_year' => 1819,
            'death_year' => 1896,
            'nationality' => 'Alemana',
            'era' => 'Romanticismo',
        ])->assertCreated()
            ->assertJsonPath('data.full_name', 'Clara Schumann ZZ')
            ->assertJsonPath('data.birth_year', 1819);
    }

    public function test_instrument_and_tag_are_unique(): void
    {
        $this->actingAsRole(RoleName::Librarian);

        $this->postJson('/api/v1/instruments', ['name' => 'Theremin ZZ', 'family' => 'Electrónico'])
            ->assertCreated()->assertJsonPath('data.family', 'Electrónico');
        $this->postJson('/api/v1/instruments', ['name' => 'Theremin ZZ'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->postJson('/api/v1/tags', ['name' => 'Obra Maestra ZZ'])
            ->assertCreated()->assertJsonPath('data.slug', 'obra-maestra-zz');
        $this->postJson('/api/v1/tags', ['name' => 'obra maestra zz'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    public function test_search_filters_case_insensitively_and_escapes_wildcards(): void
    {
        $this->actingAsRole(RoleName::Reader);
        Composer::create(['full_name' => 'Zzqx Beethoven']);
        Composer::create(['full_name' => 'Zzqx Mozart']);
        Instrument::create(['name' => 'Zzqx 100% Laúd']);
        Tag::create(['name' => 'Zzqx Sacra', 'slug' => 'zzqx-sacra']);

        $this->getJson('/api/v1/composers?search=zzqx beet')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Zzqx Beethoven');

        // "%" se busca literalmente, no como comodín.
        $this->getJson('/api/v1/instruments?search='.urlencode('zzqx 100%'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/instruments?search='.urlencode('zzqx%laúd'))->assertOk()->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/tags?search=ZZQX&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.per_page', 1);

        $this->getJson('/api/v1/tags?per_page=500')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_inactive_user_is_rejected(): void
    {
        $user = User::factory()->inactive()->withRole(RoleName::Librarian)->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/genres')->assertForbidden();
    }
}
