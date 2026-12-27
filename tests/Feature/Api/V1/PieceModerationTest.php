<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\PieceStatus;
use App\Enums\RoleName;
use App\Models\Piece;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PieceModerationTest extends TestCase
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

    private function makePiece(User $creator, PieceStatus $status, string $title = 'Pieza en revisión'): Piece
    {
        $piece = new Piece(['title' => $title]);
        $piece->created_by = $creator->id;
        $piece->status = $status;
        $piece->save();

        return $piece;
    }

    public function test_unauthenticated_requests_get_401(): void
    {
        $piece = $this->makePiece($this->userWithRole(RoleName::Collaborator), PieceStatus::PendingReview);

        $this->patchJson("/api/v1/pieces/{$piece->uuid}/approve")->assertUnauthorized();
        $this->patchJson("/api/v1/pieces/{$piece->uuid}/archive")->assertUnauthorized();
        $this->postJson('/api/v1/pieces', ['title' => 'Anónima'])->assertUnauthorized();
        $this->getJson('/api/v1/pieces')->assertUnauthorized();
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();
    }

    public function test_users_without_permission_get_403(): void
    {
        $piece = $this->makePiece($this->userWithRole(RoleName::Collaborator), PieceStatus::PendingReview);

        Sanctum::actingAs($this->userWithRole(RoleName::Reader));
        $this->postJson('/api/v1/pieces', ['title' => 'No'])->assertForbidden();
        $this->postJson('/api/v1/tags', ['name' => 'No'])->assertForbidden();
        $this->patchJson("/api/v1/pieces/{$piece->uuid}/approve")->assertForbidden();
        $this->getJson('/api/v1/admin/users')->assertForbidden();

        Sanctum::actingAs($this->userWithRole(RoleName::Librarian));
        $this->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_collaborator_piece_goes_to_review_and_cannot_be_self_approved(): void
    {
        $collaborator = $this->userWithRole(RoleName::Collaborator);
        Sanctum::actingAs($collaborator);

        $explicit = $this->postJson('/api/v1/pieces', ['title' => 'Para revisión', 'status' => 'pending_review'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_review')
            ->json('data.id');

        // Pedir "published" sin piece:approve también acaba en pending_review.
        $forced = $this->postJson('/api/v1/pieces', ['title' => 'Quiere publicarse', 'status' => 'published'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_review')
            ->assertJsonPath('data.abilities.approve', false)
            ->json('data.id');

        foreach ([$explicit, $forced] as $uuid) {
            $this->patchJson("/api/v1/pieces/{$uuid}/approve")->assertForbidden();
            $this->patchJson("/api/v1/pieces/{$uuid}/archive")->assertForbidden();
            $this->assertDatabaseHas('pieces', ['uuid' => $uuid, 'status' => 'pending_review', 'approved_by' => null]);
        }
    }

    public function test_librarian_approves_and_archives(): void
    {
        $piece = $this->makePiece($this->userWithRole(RoleName::Collaborator), PieceStatus::PendingReview);
        $librarian = $this->userWithRole(RoleName::Librarian);
        Sanctum::actingAs($librarian);

        $this->patchJson("/api/v1/pieces/{$piece->uuid}/approve")
            ->assertOk()
            ->assertJsonPath('data.id', $piece->uuid)
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.approved_by.id', $librarian->id);

        $piece->refresh();
        $this->assertSame(PieceStatus::Published, $piece->status);
        $this->assertSame($librarian->id, $piece->approved_by);

        $this->patchJson("/api/v1/pieces/{$piece->uuid}/approve")
            ->assertStatus(409)
            ->assertJsonPath('current_status', 'published');

        $archiver = $this->userWithRole(RoleName::Admin);
        Sanctum::actingAs($archiver);

        $this->patchJson("/api/v1/pieces/{$piece->uuid}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.approved_by.id', $archiver->id);
        $this->patchJson("/api/v1/pieces/{$piece->uuid}/archive")->assertStatus(409);

        // Volver a publicar una pieza archivada.
        $this->patchJson("/api/v1/pieces/{$piece->uuid}/approve")->assertOk()->assertJsonPath('data.status', 'published');
    }

    public function test_moderation_of_missing_or_deleted_piece_returns_404(): void
    {
        $piece = $this->makePiece($this->userWithRole(RoleName::Collaborator), PieceStatus::PendingReview);
        $piece->delete();
        Sanctum::actingAs($this->userWithRole(RoleName::Librarian));

        $this->patchJson("/api/v1/pieces/{$piece->uuid}/approve")->assertNotFound();
        $this->patchJson('/api/v1/pieces/0190a1b2-0000-7000-8000-000000000000/archive')->assertNotFound();
    }

    /**
     * Recorrido completo: colaborador propone, bibliotecario aprueba y un lector
     * la encuentra buscando sin tildes y combinando filtros.
     */
    public function test_approved_piece_is_found_by_readers_ignoring_accents_and_combining_filters(): void
    {
        $tag = Tag::create(['name' => 'Primavera ZZ', 'slug' => 'primavera-zz']);

        Sanctum::actingAs($this->userWithRole(RoleName::Collaborator));
        $uuid = $this->postJson('/api/v1/pieces', [
            'title' => 'Canción de la Montaña Azul',
            'status' => 'pending_review',
            'difficulty_level' => 'intermediate',
            'composition_year' => 1911,
            'tags' => [$tag->id],
        ])->assertCreated()->json('data.id');

        $reader = $this->userWithRole(RoleName::Reader);
        $query = "/api/v1/pieces?q=cancion%20montana&tag_id={$tag->id}&difficulty_level=intermediate&year_from=1900&year_to=1920";

        Sanctum::actingAs($reader);
        $this->getJson($query)->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($this->userWithRole(RoleName::Librarian));
        $this->patchJson("/api/v1/pieces/{$uuid}/approve")->assertOk();

        Sanctum::actingAs($reader);
        $this->getJson($query)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $uuid)
            ->assertJsonPath('data.0.title', 'Canción de la Montaña Azul');

        $this->getJson("/api/v1/pieces?q=cancion&tag_id={$tag->id}&difficulty_level=advanced")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
