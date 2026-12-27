<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\PieceStatus;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Transición editorial no válida (p. ej. aprobar una pieza ya publicada).
 * Laravel la convierte en 409 Conflict mediante render().
 */
final class InvalidPieceTransitionException extends RuntimeException
{
    public function __construct(
        public readonly PieceStatus $from,
        public readonly PieceStatus $to,
    ) {
        parent::__construct("La pieza ya está en estado {$from->value}; no se puede pasar a {$to->value}.");
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'current_status' => $this->from->value,
        ], 409);
    }
}
