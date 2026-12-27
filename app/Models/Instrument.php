<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $family
 */
class Instrument extends Model
{
    protected $table = 'instruments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'family',
    ];

    /**
     * @return BelongsToMany<Piece, $this, InstrumentPiece>
     */
    public function pieces(): BelongsToMany
    {
        return $this->belongsToMany(Piece::class, 'instrument_piece')
            ->using(InstrumentPiece::class)
            ->withPivot('quantity', 'is_solo');
    }
}
