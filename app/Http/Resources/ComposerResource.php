<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Composer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Composer
 */
class ComposerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'birth_year' => $this->birth_year,
            'death_year' => $this->death_year,
            'nationality' => $this->nationality,
            'era' => $this->era,
            'bio' => $this->bio,
            // Solo cuando se carga desde una pieza (pivote composer_piece).
            'contribution_role' => $this->whenPivotLoaded('composer_piece', fn (): string => $this->pivot->contribution_role),
        ];
    }
}
