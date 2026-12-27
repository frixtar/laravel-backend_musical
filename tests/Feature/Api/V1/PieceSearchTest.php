<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Composer;
use App\Models\Genre;
use App\Models\Instrument;
use App\Models\Piece;
use App\Models\PieceFile;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PieceSearchTest extends TestCase
{
    use DatabaseTransactions;

    private User $librarian;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->librarian = User::factory()->withRole(RoleName::Librarian)->create();
        Sanctum::actingAs($this->librarian);
    }

    /**
     * Crea la pieza por la API para que pase por CreatePieceAction (y su search_vector).
     *
     * @param  array<string, mixed>  $payload
     */
    private function createPiece(array $payload): Piece
    {
        $uuid = $this->postJson('/api/v1/pieces', $payload + ['status' => 'published'])
            ->assertCreated()
            ->json('data.id');

        return Piece::where('uuid', $uuid)->firstOrFail();
    }

    private function vectorMatches(Piece $piece, string $tsQuery): bool
    {
        $row = DB::selectOne(
            'SELECT search_vector @@ to_tsquery(?::regconfig, unaccent(?)) AS hit FROM pieces WHERE id = ?',
            [config('biblioteca.search.text_config'), $tsQuery, $piece->id],
        );

        return (bool) $row->hit;
    }

    /**
     * @return list<string>
     */
    private function titlesFor(string $query): array
    {
        return array_column($this->getJson('/api/v1/pieces?'.$query)->assertOk()->json('data'), 'title');
    }

    public function test_search_vector_uses_weights_and_ignores_accents(): void
    {
        $piece = $this->createPiece([
            'title' => 'Serenata Qwertina',
            'catalog_number' => 'BWV 1046',
            'subtitle' => 'Para cuerdas',
            'composers' => [['id' => Composer::create(['full_name' => 'Johann Pachelbel'])->id]],
            'tags' => [Tag::create(['name' => 'Navideño', 'slug' => 'navideno-zz'])->id],
            'instruments' => [['id' => Instrument::create(['name' => 'Clavecín ZZ'])->id]],
        ]);

        $this->assertTrue($this->vectorMatches($piece, 'qwertina:A'));
        $this->assertTrue($this->vectorMatches($piece, '1046:A'));
        $this->assertTrue($this->vectorMatches($piece, 'cuerdas:B'));
        $this->assertTrue($this->vectorMatches($piece, 'pachelbel:B'));
        $this->assertFalse($this->vectorMatches($piece, 'pachelbel:A'));
        $this->assertTrue($this->vectorMatches($piece, 'clavecin:C'));
        $this->assertTrue($this->vectorMatches($piece, 'navideno:C'));
        $this->assertFalse($this->vectorMatches($piece, 'navideno:AB'));
    }

    public function test_search_ignores_accents_and_case(): void
    {
        $this->createPiece(['title' => 'Canción de cuna Zorongo']);

        $this->assertSame(['Canción de cuna Zorongo'], $this->titlesFor('q=cancion'));
        $this->assertSame(['Canción de cuna Zorongo'], $this->titlesFor('q='.urlencode('CANCIÓN zorongo')));
    }

    public function test_search_matches_composers_tags_and_instruments(): void
    {
        $this->createPiece([
            'title' => 'Obra sin pistas en el título',
            'composers' => [['id' => Composer::create(['full_name' => 'Hildegard von Bingen'])->id]],
            'tags' => [Tag::create(['name' => 'Gregoriano', 'slug' => 'gregoriano-zz'])->id],
            'instruments' => [['id' => Instrument::create(['name' => 'Zanfona'])->id]],
        ]);

        foreach (['bingen', 'gregoriano', 'zanfona'] as $term) {
            $this->assertSame(['Obra sin pistas en el título'], $this->titlesFor("q={$term}"), $term);
        }
    }

    public function test_results_are_ordered_by_relevance(): void
    {
        $tag = Tag::create(['name' => 'Lumbrera', 'slug' => 'lumbrera-zz']);
        $this->createPiece(['title' => 'Obertura festiva', 'tags' => [$tag->id]]);
        $this->createPiece(['title' => 'Lumbrera']);

        $response = $this->getJson('/api/v1/pieces?q=lumbrera')->assertOk();

        $this->assertSame(['Lumbrera', 'Obertura festiva'], array_column($response->json('data'), 'title'));
    }

    public function test_trigram_fallback_finds_typos(): void
    {
        $this->createPiece(['title' => 'Nocturno']);

        $this->assertSame(['Nocturno'], $this->titlesFor('q=Nocturnno'));
        $this->assertSame([], $this->titlesFor('q=xyzzyplugh'));
    }

    public function test_faceted_filters_combine(): void
    {
        $genre = Genre::create(['name' => 'Fuga ZZ', 'slug' => 'fuga-zz']);
        $composer = Composer::create(['full_name' => 'Compositor Faceta']);
        $instrument = Instrument::create(['name' => 'Órgano ZZ']);
        $tag = Tag::create(['name' => 'Faceta', 'slug' => 'faceta-zz']);

        $full = $this->createPiece([
            'title' => 'Completa',
            'genre_id' => $genre->id,
            'difficulty_level' => 'advanced',
            'musical_key' => 'C minor',
            'composition_year' => 1720,
            'composers' => [['id' => $composer->id]],
            'instruments' => [['id' => $instrument->id]],
            'tags' => [$tag->id],
        ]);
        $this->createPiece([
            'title' => 'Parcial',
            'genre_id' => $genre->id,
            'difficulty_level' => 'beginner',
            'musical_key' => 'C minor',
            'composition_year' => 1850,
        ]);

        $file = new PieceFile([
            'file_type' => 'midi', 'label' => 'MIDI', 'disk' => 'local', 'file_path' => 'pieces/x.mid',
            'mime_type' => 'audio/midi', 'file_size_bytes' => 10, 'is_public' => true,
        ]);
        $file->piece_id = $full->id;
        $file->uploaded_by = $this->librarian->id;
        $file->save();

        $g = "genre_id={$genre->id}";

        $this->assertEqualsCanonicalizing(['Completa', 'Parcial'], $this->titlesFor($g));
        $this->assertSame(['Completa'], $this->titlesFor("{$g}&difficulty_level=advanced"));
        $this->assertEqualsCanonicalizing(['Completa', 'Parcial'], $this->titlesFor("{$g}&musical_key=".urlencode('C minor')));
        $this->assertSame(['Parcial'], $this->titlesFor("{$g}&year_from=1800"));
        $this->assertSame(['Completa'], $this->titlesFor("{$g}&year_from=1700&year_to=1750"));
        $this->assertSame(['Completa'], $this->titlesFor("composer_id={$composer->id}"));
        $this->assertSame(['Completa'], $this->titlesFor("instrument_id={$instrument->id}"));
        $this->assertSame(['Completa'], $this->titlesFor("tag_id={$tag->id}"));
        $this->assertSame(['Completa'], $this->titlesFor("{$g}&file_type=midi"));
        $this->assertSame([], $this->titlesFor("{$g}&file_type=audio"));
        $this->assertSame([], $this->titlesFor("{$g}&difficulty_level=beginner&tag_id={$tag->id}"));
        $this->assertSame(['Completa'], $this->titlesFor("{$g}&q=completa&year_to=1750"));
    }

    public function test_non_approvers_only_see_published(): void
    {
        $this->createPiece(['title' => 'Estado publicado Kappa']);
        $this->createPiece(['title' => 'Estado borrador Kappa', 'status' => 'draft']);

        $this->assertEqualsCanonicalizing(
            ['Estado publicado Kappa', 'Estado borrador Kappa'],
            $this->titlesFor('q=kappa'),
        );
        $this->assertSame(['Estado borrador Kappa'], $this->titlesFor('q=kappa&status=draft'));

        foreach ([RoleName::Reader, RoleName::Collaborator] as $role) {
            Sanctum::actingAs(User::factory()->withRole($role)->create());

            $this->assertSame(['Estado publicado Kappa'], $this->titlesFor('q=kappa'), $role->value);
            $this->assertSame(['Estado publicado Kappa'], $this->titlesFor('q=kappa&status=draft'), $role->value);
        }
    }

    public function test_update_refreshes_search_vector(): void
    {
        $piece = $this->createPiece(['title' => 'Pieza para reetiquetar']);
        $this->assertSame([], $this->titlesFor('q=ostinato'));

        $tag = Tag::create(['name' => 'Ostinato', 'slug' => 'ostinato-zz']);
        $this->patchJson("/api/v1/pieces/{$piece->uuid}", ['tags' => [$tag->id]])->assertOk();

        $this->assertSame(['Pieza para reetiquetar'], $this->titlesFor('q=ostinato'));
    }

    public function test_reindex_command_rebuilds_all_vectors(): void
    {
        $first = $this->createPiece(['title' => 'Reindexada Alfa']);
        $second = $this->createPiece(['title' => 'Reindexada Beta']);
        $second->delete();
        DB::table('pieces')->whereIn('id', [$first->id, $second->id])->update(['search_vector' => null]);

        $this->artisan('pieces:reindex', ['--chunk' => 1])->assertSuccessful();

        $this->assertTrue($this->vectorMatches($first, 'alfa:A'));
        $this->assertTrue($this->vectorMatches($second, 'beta:A'));
        $this->artisan('pieces:reindex', ['--chunk' => 0])->assertFailed();
    }

    public function test_validation_and_pagination(): void
    {
        $this->getJson('/api/v1/pieces?year_from=1900&year_to=1800')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('year_to');
        $this->getJson('/api/v1/pieces?file_type=exe&status=borrado')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file_type', 'status']);

        for ($i = 1; $i <= 3; $i++) {
            $this->createPiece(['title' => "Paginada Omega {$i}"]);
        }

        $this->getJson('/api/v1/pieces?q=omega&per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.current_page', 2);
    }
}
