<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\PieceStatus;
use App\Enums\RoleName;
use App\Models\Composer;
use App\Models\Genre;
use App\Models\Instrument;
use App\Models\Piece;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PieceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function userWithRole(RoleName $role): User
    {
        return User::factory()->withRole($role)->create();
    }

    private function makePiece(User $creator, PieceStatus $status = PieceStatus::Draft, string $title = 'Pieza de prueba'): Piece
    {
        $piece = new Piece(['title' => $title]);
        $piece->created_by = $creator->id;
        $piece->status = $status;
        $piece->save();

        return $piece;
    }

    /**
     * @return array<string, mixed>
     */
    private function fullPayload(): array
    {
        $genre = Genre::create(['name' => 'Sonata ZZ', 'slug' => 'sonata-zz']);
        $composer = Composer::create(['full_name' => 'Fanny Mendelssohn ZZ']);
        $arranger = Composer::create(['full_name' => 'Arreglista ZZ']);
        $violin = Instrument::create(['name' => 'Violín ZZ']);
        $piano = Instrument::create(['name' => 'Piano ZZ']);
        $tag = Tag::create(['name' => 'Romántico ZZ', 'slug' => 'romantico-zz']);

        return [
            'title' => 'Sonata para violín',
            'subtitle' => 'En re menor',
            'catalog_number' => 'H-U 12',
            'composition_year' => 1823,
            'musical_key' => 'D minor',
            'duration_seconds' => 1260,
            'difficulty_level' => 'advanced',
            'genre_id' => $genre->id,
            'metadata' => ['edition' => 'Urtext', 'movements' => 3],
            'composers' => [
                ['id' => $composer->id],
                ['id' => $composer->id, 'contribution_role' => 'lyricist'],
                ['id' => $arranger->id, 'contribution_role' => 'arranger'],
            ],
            'instruments' => [
                ['id' => $violin->id, 'quantity' => 1, 'is_solo' => true],
                ['id' => $piano->id],
            ],
            'tags' => [$tag->id],
        ];
    }

    public function test_collaborator_creates_piece_with_pivots_and_forced_status(): void
    {
        $user = $this->userWithRole(RoleName::Collaborator);
        Sanctum::actingAs($user);
        $payload = $this->fullPayload() + ['status' => 'published'];

        $response = $this->postJson('/api/v1/pieces', $payload)->assertCreated();

        $response->assertJsonPath('data.status', 'pending_review')
            ->assertJsonPath('data.title', 'Sonata para violín')
            ->assertJsonPath('data.metadata.edition', 'Urtext')
            ->assertJsonPath('data.genre.slug', 'sonata-zz')
            ->assertJsonPath('data.created_by.id', $user->id)
            ->assertJsonPath('data.approved_by', null)
            ->assertJsonPath('data.abilities.update', true)
            ->assertJsonPath('data.abilities.approve', false)
            ->assertJsonCount(3, 'data.composers')
            ->assertJsonCount(2, 'data.instruments')
            ->assertJsonCount(1, 'data.tags');

        $piece = Piece::where('uuid', $response->json('data.id'))->firstOrFail();

        $this->assertSame($user->id, $piece->created_by);
        $this->assertSame(PieceStatus::PendingReview, $piece->status);
        $this->assertSame(3, DB::table('composer_piece')->where('piece_id', $piece->id)->count());
        $this->assertDatabaseHas('composer_piece', ['piece_id' => $piece->id, 'contribution_role' => 'composer']);
        $this->assertDatabaseHas('composer_piece', ['piece_id' => $piece->id, 'contribution_role' => 'lyricist']);
        $this->assertDatabaseHas('instrument_piece', ['piece_id' => $piece->id, 'quantity' => 1, 'is_solo' => true]);
        $this->assertDatabaseHas('instrument_piece', ['piece_id' => $piece->id, 'is_solo' => false]);
    }

    public function test_collaborator_without_status_creates_draft(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Collaborator));

        $this->postJson('/api/v1/pieces', ['title' => 'Boceto'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.metadata', []);
    }

    public function test_librarian_can_publish_and_is_recorded_as_approver(): void
    {
        $librarian = $this->userWithRole(RoleName::Librarian);
        Sanctum::actingAs($librarian);

        $this->postJson('/api/v1/pieces', ['title' => 'Publicada', 'status' => 'published'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.approved_by.id', $librarian->id);
    }

    public function test_reader_cannot_create(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Reader));

        $this->postJson('/api/v1/pieces', ['title' => 'No'])->assertForbidden();
    }

    public function test_validation_rejects_bad_payloads(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Collaborator));
        $composer = Composer::create(['full_name' => 'Duplicado ZZ']);
        $instrument = Instrument::create(['name' => 'Oboe ZZ']);

        $this->postJson('/api/v1/pieces', [
            'title' => '',
            'status' => 'borrado',
            'metadata' => ['lista', 'no', 'objeto'],
            'composers' => [['id' => $composer->id], ['id' => $composer->id, 'contribution_role' => 'composer']],
            'instruments' => [['id' => $instrument->id, 'quantity' => 0], ['id' => $instrument->id]],
            'tags' => [999999999],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'title', 'status', 'metadata', 'composers.1', 'instruments.0.quantity', 'instruments.0.id', 'tags.0',
        ]);
    }

    public function test_metadata_accepts_json_string(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Collaborator));

        $this->postJson('/api/v1/pieces', ['title' => 'Con metadata', 'metadata' => '{"source":"IMSLP"}'])
            ->assertCreated()
            ->assertJsonPath('data.metadata.source', 'IMSLP');
    }

    public function test_owner_updates_draft_and_partial_update_keeps_pivots(): void
    {
        $owner = $this->userWithRole(RoleName::Collaborator);
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/v1/pieces', $this->fullPayload())->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/pieces/{$id}", ['subtitle' => 'Revisada'])
            ->assertOk()
            ->assertJsonPath('data.subtitle', 'Revisada')
            ->assertJsonCount(3, 'data.composers')
            ->assertJsonCount(1, 'data.tags');

        $this->patchJson("/api/v1/pieces/{$id}", ['tags' => [], 'status' => 'archived'])
            ->assertOk()
            ->assertJsonCount(0, 'data.tags')
            ->assertJsonPath('data.status', 'pending_review');
    }

    public function test_collaborator_cannot_edit_or_delete_others_or_published_pieces(): void
    {
        $owner = $this->userWithRole(RoleName::Collaborator);
        $other = $this->userWithRole(RoleName::Collaborator);
        $draft = $this->makePiece($owner);
        $published = $this->makePiece($owner, PieceStatus::Published);

        Sanctum::actingAs($other);
        $this->patchJson("/api/v1/pieces/{$draft->uuid}", ['title' => 'Ajeno'])->assertForbidden();
        $this->deleteJson("/api/v1/pieces/{$draft->uuid}")->assertForbidden();

        Sanctum::actingAs($owner);
        $this->patchJson("/api/v1/pieces/{$published->uuid}", ['title' => 'Cambio'])->assertForbidden();
        $this->deleteJson("/api/v1/pieces/{$published->uuid}")->assertForbidden();
        $this->deleteJson("/api/v1/pieces/{$draft->uuid}")->assertNoContent();

        $this->assertSoftDeleted('pieces', ['id' => $draft->id]);
    }

    public function test_librarian_edits_any_piece_and_unpublishing_clears_approver(): void
    {
        $owner = $this->userWithRole(RoleName::Collaborator);
        $librarian = $this->userWithRole(RoleName::Librarian);
        $piece = $this->makePiece($owner, PieceStatus::PendingReview);
        Sanctum::actingAs($librarian);

        $this->patchJson("/api/v1/pieces/{$piece->uuid}", ['status' => 'published'])
            ->assertOk()
            ->assertJsonPath('data.approved_by.id', $librarian->id);

        $this->patchJson("/api/v1/pieces/{$piece->uuid}", ['status' => 'draft'])
            ->assertOk()
            ->assertJsonPath('data.approved_by', null);
    }

    public function test_visibility_of_unpublished_pieces(): void
    {
        $owner = $this->userWithRole(RoleName::Collaborator);
        $reader = $this->userWithRole(RoleName::Reader);
        $draft = $this->makePiece($owner, PieceStatus::Draft, 'Zzvis borrador');
        $this->makePiece($owner, PieceStatus::Published, 'Zzvis publicada');

        Sanctum::actingAs($reader);
        $this->getJson("/api/v1/pieces/{$draft->uuid}")->assertForbidden();
        $this->getJson('/api/v1/pieces?search=zzvis')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Zzvis publicada')
            ->assertJsonPath('data.0.abilities.update', false);

        // El autor puede abrir su borrador, pero el listado (Fase B3) solo muestra
        // publicadas a quien no tiene piece:approve, aunque pida status=draft.
        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/pieces/{$draft->uuid}")->assertOk();
        $this->getJson('/api/v1/pieces?q=zzvis')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/pieces?q=zzvis&status=draft')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'published');

        Sanctum::actingAs($this->userWithRole(RoleName::Librarian));
        $this->getJson('/api/v1/pieces?q=zzvis')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/pieces?q=zzvis&status=draft')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_filters_by_relations(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Librarian));
        $payload = $this->fullPayload();
        $this->postJson('/api/v1/pieces', $payload)->assertCreated();
        $this->postJson('/api/v1/pieces', ['title' => 'Sin relaciones'])->assertCreated();

        $this->getJson('/api/v1/pieces?composer_id='.$payload['composers'][0]['id'])->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/pieces?instrument_id='.$payload['instruments'][0]['id'])->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/pieces?tag_id='.$payload['tags'][0])->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/pieces?genre_id='.$payload['genre_id'])->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_index_query_count_does_not_grow_with_pieces(): void
    {
        $librarian = $this->userWithRole(RoleName::Librarian);
        Sanctum::actingAs($librarian);
        $payload = $this->fullPayload();

        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/pieces?per_page=100')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $this->postJson('/api/v1/pieces', $payload)->assertCreated();
        $withOne = $countQueries();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/pieces', ['title' => "Extra {$i}"] + $payload)->assertCreated();
        }

        $this->assertSame($withOne, $countQueries());
    }

    /**
     * Regresión: un array por encima de su máximo se rechaza sin una consulta
     * exists por elemento (antes: una por elemento, miles por petición).
     */
    public function test_oversized_relation_arrays_fail_without_per_element_queries(): void
    {
        $owner = $this->userWithRole(RoleName::Collaborator);
        Sanctum::actingAs($owner);
        $draft = $this->makePiece($owner);

        $relationQueries = 0;
        DB::listen(function ($query) use (&$relationQueries): void {
            if (preg_match('/from "(composers|instruments|tags)"/', $query->sql) === 1) {
                $relationQueries++;
            }
        });

        $oversized = [
            'composers' => array_map(static fn (int $i): array => ['id' => 900000 + $i], range(1, 51)),
            'instruments' => array_map(static fn (int $i): array => ['id' => 900000 + $i], range(1, 101)),
            'tags' => range(900001, 900051),
        ];

        $created = $this->postJson('/api/v1/pieces', ['title' => 'Demasiadas relaciones'] + $oversized)
            ->assertUnprocessable();
        $updated = $this->patchJson("/api/v1/pieces/{$draft->uuid}", $oversized)
            ->assertUnprocessable();

        foreach ([$created, $updated] as $response) {
            $errors = array_keys($response->json('errors'));
            sort($errors);
            $this->assertSame(['composers', 'instruments', 'tags'], $errors);
        }
        $this->assertSame(0, $relationQueries);

        // Dentro del máximo, cada elemento se sigue validando.
        $this->postJson('/api/v1/pieces', ['title' => 'Al límite', 'tags' => range(900001, 900050)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tags.0', 'tags.49']);
    }

    public function test_unknown_uuid_returns_404(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Reader));

        $this->getJson('/api/v1/pieces/0190a1b2-0000-7000-8000-000000000000')->assertNotFound();
        $this->getJson('/api/v1/pieces/no-es-uuid')->assertNotFound();
    }

    public function test_reader_cannot_delete_pieces(): void
    {
        $piece = $this->makePiece($this->userWithRole(RoleName::Collaborator), PieceStatus::Published);
        Sanctum::actingAs($this->userWithRole(RoleName::Reader));

        $this->deleteJson("/api/v1/pieces/{$piece->uuid}")->assertForbidden();

        $this->assertNotSoftDeleted('pieces', ['id' => $piece->id]);
    }

    public function test_librarian_deletes_any_piece_including_published(): void
    {
        $piece = $this->makePiece($this->userWithRole(RoleName::Collaborator), PieceStatus::Published);
        Sanctum::actingAs($this->userWithRole(RoleName::Librarian));

        $this->deleteJson("/api/v1/pieces/{$piece->uuid}")->assertNoContent();

        $this->assertSoftDeleted('pieces', ['id' => $piece->id]);
        $this->getJson("/api/v1/pieces/{$piece->uuid}")->assertNotFound();
    }
}
