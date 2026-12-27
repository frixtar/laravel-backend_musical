<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Models\Piece;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Borrado lógico (deleted_at). Los archivos y pivotes se conservan para poder restaurar.
 */
final class DeletePieceAction
{
    public function __construct(private readonly LockPieceForWrite $lockPiece) {}

    public function execute(User $user, Piece $piece): void
    {
        DB::transaction(function () use ($user, $piece): void {
            $this->lockPiece->execute($user, $piece, 'delete')->delete();
        });
    }
}
