<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Enums\PieceStatus;
use App\Exceptions\InvalidPieceTransitionException;
use App\Models\Piece;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Publica una pieza (desde draft, pending_review o archived) y registra al
 * moderador en approved_by. La autorización (piece:approve) la hace la ruta.
 */
final class ApprovePieceAction
{
    /**
     * @throws InvalidPieceTransitionException si ya está publicada
     */
    public function execute(Piece $piece, User $moderator): Piece
    {
        return DB::transaction(function () use ($piece, $moderator): Piece {
            // Bloqueo de fila: dos moderadores no pueden aprobar a la vez la misma pieza.
            $locked = Piece::query()->whereKey($piece->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PieceStatus::Published) {
                throw new InvalidPieceTransitionException($locked->status, PieceStatus::Published);
            }

            // Se guarda la instancia bloqueada: el modelo de la ruta puede estar desfasado.
            $locked->status = PieceStatus::Published;
            $locked->approved_by = $moderator->id;
            $locked->save();

            return $locked;
        });
    }
}
