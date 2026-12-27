<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Actions\Pieces\ApprovePieceAction;
use App\Enums\PieceStatus;
use App\Enums\RoleName;
use App\Models\Piece;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regresión: una escritura del autor que se solapa con la aprobación de un
 * moderador no debe aplicarse a la pieza ya publicada.
 *
 * Se simula una aprobación confirmada justo después de que la petición del autor
 * se autorizara (sobre el modelo de la ruta, aún en pending_review) y antes de su
 * escritura. La acción debe releer la fila bloqueada, reautorizar y responder 403
 * sin cambiar nada.
 */
class PieceApprovalRaceTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->owner = User::factory()->withRole(RoleName::Collaborator)->create();
        $this->moderator = User::factory()->withRole(RoleName::Librarian)->create();
        Sanctum::actingAs($this->owner);
    }

    public function test_title_edit_overlapping_approval_is_refused(): void
    {
        $piece = $this->pendingPiece();
        $tag = Tag::create(['name' => 'Etiqueta carrera', 'slug' => 'etiqueta-carrera']);
        $this->approveAfterFirstAuthorization($piece, 'update');

        $this->patchJson("/api/v1/pieces/{$piece->uuid}", ['title' => 'Sin revisar', 'tags' => [$tag->id]])
            ->assertForbidden();

        $row = $this->row($piece);
        $this->assertSame('Revisada', $row->title);
        $this->assertSame(PieceStatus::Published->value, $row->status);
        $this->assertSame(0, DB::table('piece_tag')->where('piece_id', $piece->id)->count());
    }

    public function test_status_change_to_draft_overlapping_approval_is_refused(): void
    {
        $piece = $this->pendingPiece();
        $this->approveAfterFirstAuthorization($piece, 'update');

        $this->patchJson("/api/v1/pieces/{$piece->uuid}", ['status' => 'draft'])
            ->assertForbidden();

        $row = $this->row($piece);
        $this->assertSame(PieceStatus::Published->value, $row->status);
        $this->assertSame($this->moderator->id, (int) $row->approved_by);
    }

    public function test_delete_overlapping_approval_is_refused(): void
    {
        $piece = $this->pendingPiece();
        $this->approveAfterFirstAuthorization($piece, 'delete');

        $this->deleteJson("/api/v1/pieces/{$piece->uuid}")->assertForbidden();

        $this->assertNull($this->row($piece)->deleted_at);
    }

    public function test_upload_overlapping_approval_is_refused_and_stored_file_is_removed(): void
    {
        config(['biblioteca.files.disk' => 'local']);
        Storage::fake('local');
        $piece = $this->pendingPiece();
        $this->approveAfterFirstAuthorization($piece, 'uploadFile');

        $this->post("/api/v1/pieces/{$piece->uuid}/files", [
            'file' => UploadedFile::fake()->createWithContent('parte.txt', "contenido\n"),
            'file_type' => 'other',
            'label' => 'Tardío',
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->assertSame(0, DB::table('piece_files')->where('piece_id', $piece->id)->count());
        $this->assertSame([], Storage::disk('local')->allFiles("pieces/{$piece->uuid}"));
    }

    public function test_owner_writes_still_succeed_when_no_approval_intervenes(): void
    {
        config(['biblioteca.files.disk' => 'local']);
        Storage::fake('local');
        $piece = $this->pendingPiece();

        $this->patchJson("/api/v1/pieces/{$piece->uuid}", ['title' => 'Corregida'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Corregida');

        $this->post("/api/v1/pieces/{$piece->uuid}/files", [
            'file' => UploadedFile::fake()->createWithContent('parte.txt', "contenido\n"),
            'file_type' => 'other',
            'label' => 'A tiempo',
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->deleteJson("/api/v1/pieces/{$piece->uuid}")->assertNoContent();
        $this->assertNotNull($this->row($piece)->deleted_at);
    }

    public function test_approval_saves_the_locked_row_even_if_the_route_model_is_stale(): void
    {
        $piece = $this->pendingPiece();
        // La ruta cargó la pieza como published y otra petición la archivó después:
        // en el modelo desfasado "published" no sería un cambio y no se guardaría.
        DB::table('pieces')->where('id', $piece->id)->update(['status' => PieceStatus::Published->value]);
        $stale = Piece::query()->findOrFail($piece->id);
        DB::table('pieces')->where('id', $piece->id)->update(['status' => PieceStatus::Archived->value]);

        app(ApprovePieceAction::class)->execute($stale, $this->moderator);

        $this->assertSame(PieceStatus::Published->value, $this->row($piece)->status);
    }

    private function pendingPiece(): Piece
    {
        $piece = new Piece(['title' => 'Revisada']);
        $piece->created_by = $this->owner->id;
        $piece->status = PieceStatus::PendingReview;
        $piece->save();

        return $piece;
    }

    /**
     * La primera vez que la política concede $ability (la autorización de la
     * petición, sobre el modelo de la ruta), un moderador publica la pieza.
     */
    private function approveAfterFirstAuthorization(Piece $piece, string $ability): void
    {
        $fired = false;

        Gate::after(function ($user, string $checked, $result) use (&$fired, $piece, $ability): void {
            if ($fired || $checked !== $ability || $result !== true) {
                return;
            }

            $fired = true;
            DB::table('pieces')->where('id', $piece->id)->update([
                'status' => PieceStatus::Published->value,
                'approved_by' => $this->moderator->id,
            ]);
        });
    }

    private function row(Piece $piece): object
    {
        $row = DB::table('pieces')->where('id', $piece->id)->first(['title', 'status', 'approved_by', 'deleted_at']);
        $this->assertNotNull($row);

        return $row;
    }
}
