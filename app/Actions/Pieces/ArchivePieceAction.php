<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Enums\PieceStatus;
use App\Exceptions\InvalidPieceTransitionException;
use App\Models\Piece;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Archiva una pieza (sale del catálogo público sin borrarse) y registra en
 * approved_by al moderador que tomó la decisión. Autorización: piece:approve.
 */
final class ArchivePieceAction
{
    /**
     * @throws InvalidPieceTransitionException si ya está archivada
     */
    public function execute(Piece $piece, User $moderator): Piece
    {
        return DB::transaction(function () use ($piece, $moderator): Piece {
            $locked = Piece::query()->whereKey($piece->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PieceStatus::Archived) {
                throw new InvalidPieceTransitionException($locked->status, PieceStatus::Archived);
            }

            // Se guarda la instancia bloqueada: el modelo de la ruta puede estar desfasado.
            $locked->status = PieceStatus::Archived;
            $locked->approved_by = $moderator->id;
            $locked->save();

            return $locked;
        });
    }
}
