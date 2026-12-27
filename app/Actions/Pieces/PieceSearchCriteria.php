<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Enums\PieceFileType;
use App\Enums\PieceStatus;

/**
 * Criterios ya validados del buscador de piezas. null = filtro no aplicado.
 */
final readonly class PieceSearchCriteria
{
    public function __construct(
        public ?string $q = null,
        public ?PieceStatus $status = null,
        public ?int $genreId = null,
        public ?int $composerId = null,
        public ?int $instrumentId = null,
        public ?int $tagId = null,
        public ?string $difficultyLevel = null,
        public ?string $musicalKey = null,
        public ?int $yearFrom = null,
        public ?int $yearTo = null,
        public ?PieceFileType $fileType = null,
        public int $perPage = 20,
    ) {}
}
