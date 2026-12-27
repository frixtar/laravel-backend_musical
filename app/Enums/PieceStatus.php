<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Valores permitidos por el CHECK chk_pieces_status del changelog.
 */
enum PieceStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Published = 'published';
    case Archived = 'archived';
}
