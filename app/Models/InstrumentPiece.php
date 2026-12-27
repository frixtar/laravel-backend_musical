<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivote instrument_piece: necesario para castear is_solo a booleano y quantity a entero.
 *
 * @property int $instrument_id
 * @property int $piece_id
 * @property int $quantity
 * @property bool $is_solo
 */
class InstrumentPiece extends Pivot
{
    protected $table = 'instrument_piece';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'is_solo' => 'boolean',
        ];
    }
}
