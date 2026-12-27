<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Models\Piece;

/**
 * Borrado lógico (deleted_at). Los archivos y pivotes se conservan para poder restaurar.
 */
final class DeletePieceAction
{
    public function execute(Piece $piece): void
    {
        $piece->delete();
    }
}
