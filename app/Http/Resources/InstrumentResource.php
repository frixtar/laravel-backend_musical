<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Instrument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Instrument
 */
class InstrumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'family' => $this->family,
            // Solo cuando se carga desde una pieza (pivote instrument_piece).
            'quantity' => $this->whenPivotLoaded('instrument_piece', fn (): int => $this->pivot->quantity),
            'is_solo' => $this->whenPivotLoaded('instrument_piece', fn (): bool => $this->pivot->is_solo),
        ];
    }
}
