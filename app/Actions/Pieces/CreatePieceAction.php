<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Models\Piece;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreatePieceAction
{
    public function __construct(
        private readonly ResolvePieceStatus $resolveStatus,
        private readonly SyncPieceRelationsAction $syncRelations,
        private readonly UpdatePieceSearchVectorAction $updateSearchVector,
    ) {}

    public function execute(User $user, PieceData $data): Piece
    {
        return DB::transaction(function () use ($user, $data): Piece {
            $piece = new Piece($data->attributes);
            $piece->created_by = $user->id;
            $this->resolveStatus->apply($piece, $user, $data->status);
            $piece->save();

            $this->syncRelations->execute($piece, $data);
            $this->updateSearchVector->execute($piece);

            return $piece;
        });
    }
}
