<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Enums\PieceStatus;

/**
 * Datos ya validados de una pieza. En las listas de relaciones, null significa
 * "no tocar" (actualización parcial) y [] significa "vaciar".
 */
final readonly class PieceData
{
    /**
     * @param  array<string, mixed>  $attributes  columnas asignables de pieces presentes en la petición
     * @param  list<array{id: int, contribution_role: string}>|null  $composers
     * @param  array<int, array{quantity: int, is_solo: bool}>|null  $instruments  indexado por instrument_id
     * @param  list<int>|null  $tags
     */
    public function __construct(
        public array $attributes,
        public ?PieceStatus $status,
        public ?array $composers,
        public ?array $instruments,
        public ?array $tags,
    ) {}
}
