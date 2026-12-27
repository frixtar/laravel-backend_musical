<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Enums\PermissionName;
use App\Enums\PieceStatus;
use App\Models\Piece;
use App\Models\User;

/**
 * Regla de estado: sin piece:approve solo se permiten draft y pending_review
 * (cualquier otro estado pedido se fuerza a pending_review). Con piece:approve,
 * publicar registra al aprobador; volver a borrador o revisión lo limpia.
 */
final class ResolvePieceStatus
{
    public function apply(Piece $piece, User $user, ?PieceStatus $requested): void
    {
        $current = $piece->exists ? $piece->status : null;
        $target = $requested ?? $current ?? PieceStatus::Draft;

        if (! $user->checkPermissionTo(PermissionName::PieceApprove->value)
            && ! in_array($target, Piece::ownerEditableStatuses(), true)) {
            $target = PieceStatus::PendingReview;
        }

        if ($target === PieceStatus::Published && ($current !== PieceStatus::Published || $piece->approved_by === null)) {
            $piece->approved_by = $user->id;
        } elseif (in_array($target, Piece::ownerEditableStatuses(), true)) {
            $piece->approved_by = null;
        }

        $piece->status = $target;
    }
}
