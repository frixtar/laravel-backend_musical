<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Models\Piece;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdatePieceAction
{
    public function __construct(
        private readonly LockPieceForWrite $lockPiece,
        private readonly ResolvePieceStatus $resolveStatus,
        private readonly SyncPieceRelationsAction $syncRelations,
        private readonly UpdatePieceSearchVectorAction $updateSearchVector,
    ) {}

    public function execute(User $user, Piece $piece, PieceData $data): Piece
    {
        return DB::transaction(function () use ($user, $piece, $data): Piece {
            // Se escribe sobre la fila bloqueada y reautorizada, no sobre el modelo de la ruta.
            $piece = $this->lockPiece->execute($user, $piece, 'update');

            $piece->fill($data->attributes);
            $this->resolveStatus->apply($piece, $user, $data->status);
            $piece->save();

            $this->syncRelations->execute($piece, $data);
            $this->updateSearchVector->execute($piece);

            return $piece;
        });
    }
}
