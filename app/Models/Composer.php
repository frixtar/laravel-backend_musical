<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $full_name
 * @property int|null $birth_year
 * @property int|null $death_year
 * @property string|null $nationality
 * @property string|null $era
 * @property string|null $bio
 */
class Composer extends Model
{
    protected $table = 'composers';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'full_name',
        'birth_year',
        'death_year',
        'nationality',
        'era',
        'bio',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_year' => 'integer',
            'death_year' => 'integer',
        ];
    }

    /**
     * @return BelongsToMany<Piece, $this>
     */
    public function pieces(): BelongsToMany
    {
        return $this->belongsToMany(Piece::class, 'composer_piece')
            ->withPivot('contribution_role');
    }
}
