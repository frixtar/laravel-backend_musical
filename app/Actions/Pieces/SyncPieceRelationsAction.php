<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Models\Piece;

/**
 * Sincroniza las tablas pivote de una pieza. Debe ejecutarse dentro de la
 * transacción de la Action que la llama.
 */
final class SyncPieceRelationsAction
{
    public function execute(Piece $piece, PieceData $data): void
    {
        if ($data->composers !== null) {
            // composer_piece admite el mismo compositor con varios roles
            // (PK composer_id, piece_id, contribution_role), por eso no se usa sync().
            $piece->composers()->detach();

            foreach ($data->composers as $composer) {
                $piece->composers()->attach($composer['id'], [
                    'contribution_role' => $composer['contribution_role'],
                ]);
            }
        }

        if ($data->instruments !== null) {
            $piece->instruments()->sync($data->instruments);
        }

        if ($data->tags !== null) {
            $piece->tags()->sync($data->tags);
        }
    }
}
