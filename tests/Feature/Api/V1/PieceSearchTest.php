<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Composer;
use App\Models\Instrument;
use App\Models\Piece;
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
}
