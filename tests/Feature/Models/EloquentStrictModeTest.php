<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\Piece;
use App\Models\User;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Fuera de producción Eloquent rechaza el lazy loading (N+1) y el acceso a
 * columnas no seleccionadas, para que esos errores aparezcan en los tests.
 */
class EloquentStrictModeTest extends TestCase
{
    use DatabaseTransactions;

    private function makePieces(int $count): void
    {
        $creator = User::factory()->create();

        for ($i = 0; $i < $count; $i++) {
            $piece = new Piece(['title' => "Estricta {$i}"]);
            $piece->created_by = $creator->id;
            $piece->save();
        }
    }

    public function test_lazy_loading_a_relation_on_a_collection_throws(): void
    {
        $this->makePieces(2);
        $pieces = Piece::query()->where('title', 'like', 'Estricta %')->get();

        $this->expectException(LazyLoadingViolationException::class);
        $pieces->first()?->creator;
    }

    public function test_eager_loaded_relations_are_allowed(): void
    {
        $this->makePieces(2);
        $pieces = Piece::query()->with('creator')->where('title', 'like', 'Estricta %')->get();

        $this->assertNotNull($pieces->first()?->creator);
    }

    public function test_accessing_a_column_that_was_not_selected_throws(): void
    {
        $this->makePieces(1);
        $piece = Piece::query()->select('id')->where('title', 'Estricta 0')->firstOrFail();

        $this->expectException(MissingAttributeException::class);
        $piece->title;
    }
}
