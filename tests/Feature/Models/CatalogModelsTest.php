<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Enums\PieceStatus;
use App\Models\Composer;
use App\Models\Genre;
use App\Models\Instrument;
use App\Models\Piece;
use App\Models\PieceFile;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class CatalogModelsTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makePiece(User $creator, array $attributes = []): Piece
    {
        $piece = new Piece(array_merge(['title' => 'Nocturno en mi bemol'], $attributes));
        $piece->created_by = $creator->id;
        $piece->save();

        return $piece;
    }

    public function test_piece_defaults_uuid_and_route_key(): void
    {
        $piece = $this->makePiece(User::factory()->create());
        $fresh = $piece->fresh();

        $this->assertTrue(Str::isUuid($piece->uuid));
        $this->assertSame($piece->uuid, $fresh->uuid);
        $this->assertSame('uuid', $piece->getRouteKeyName());
        $this->assertSame($piece->uuid, $piece->getRouteKey());
        $this->assertSame(PieceStatus::Draft, $fresh->status);
        $this->assertSame([], $fresh->metadata);
        $this->assertIsInt($piece->id);
    }

    public function test_piece_metadata_is_cast_to_array(): void
    {
        $piece = $this->makePiece(User::factory()->create(), [
            'metadata' => ['opus' => 9, 'publisher' => 'Henle'],
        ]);

        $this->assertEquals(['opus' => 9, 'publisher' => 'Henle'], $piece->fresh()->metadata);
    }

    public function test_piece_privileged_fields_are_not_mass_assignable(): void
    {
        $piece = new Piece([
            'title' => 'Intento',
            'status' => 'published',
            'created_by' => 999,
            'approved_by' => 999,
        ]);

        $this->assertSame(PieceStatus::Draft, $piece->status);
        $this->assertNull($piece->created_by);
        $this->assertNull($piece->approved_by);
    }

    public function test_piece_soft_deletes(): void
    {
        $piece = $this->makePiece(User::factory()->create());
        $piece->delete();

        $this->assertNull(Piece::find($piece->id));
        $this->assertNotNull(Piece::withTrashed()->find($piece->id)?->deleted_at);
    }

    public function test_piece_relations_and_pivots(): void
    {
        $creator = User::factory()->create();
        $approver = User::factory()->create();
        $genre = Genre::create(['name' => 'Romántico', 'slug' => 'romantico']);
        $piece = $this->makePiece($creator, ['genre_id' => $genre->id]);
        $piece->approved_by = $approver->id;
        $piece->save();

        $composer = Composer::create(['full_name' => 'Frédéric Chopin', 'birth_year' => 1810]);
        $piano = Instrument::create(['name' => 'Piano', 'family' => 'Teclado']);
        $tag = Tag::create(['name' => 'Nocturnos', 'slug' => 'nocturnos']);

        $piece->composers()->attach($composer->id, ['contribution_role' => 'composer']);
        $piece->instruments()->attach($piano->id, ['quantity' => 1, 'is_solo' => true]);
        $piece->tags()->attach($tag->id);

        $file = new PieceFile([
            'file_type' => 'score',
            'label' => 'Partitura',
            'file_path' => 'pieces/nocturno.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 204800,
        ]);
        $file->uploaded_by = $creator->id;
        $piece->files()->save($file);

        $piece = Piece::with(['genre', 'creator', 'approver', 'composers', 'instruments', 'tags', 'files.uploader'])
            ->findOrFail($piece->id);

        $this->assertTrue($piece->genre->is($genre));
        $this->assertTrue($piece->creator->is($creator));
        $this->assertTrue($piece->approver->is($approver));
        $this->assertSame('composer', $piece->composers->first()->pivot->contribution_role);
        $this->assertSame(1, $piece->instruments->first()->pivot->quantity);
        $this->assertTrue($piece->instruments->first()->pivot->is_solo);
        $this->assertTrue($piece->tags->first()->is($tag));
        $this->assertTrue($piece->files->first()->is_public);
        $this->assertSame('s3', $piece->files->first()->disk);
        $this->assertTrue($piece->files->first()->uploader->is($creator));

        $this->assertTrue($composer->pieces->first()->is($piece));
        $this->assertTrue($creator->createdPieces->first()->is($piece));
        $this->assertTrue($creator->uploadedFiles->first()->is($file));
        $this->assertTrue($approver->approvedPieces->first()->is($piece));
    }

    public function test_genre_parent_and_children(): void
    {
        $classical = Genre::create(['name' => 'Clásico', 'slug' => 'clasico']);
        $baroque = Genre::create(['name' => 'Barroco', 'slug' => 'barroco', 'parent_id' => $classical->id]);

        $this->assertTrue($baroque->parent->is($classical));
        $this->assertTrue($classical->children->first()->is($baroque));
        $this->assertNull($classical->parent);
    }

    public function test_user_is_active_cast(): void
    {
        $user = User::factory()->inactive()->create();

        $this->assertFalse($user->fresh()->is_active);
        $this->assertTrue(User::factory()->create()->fresh()->is_active);
    }
}
