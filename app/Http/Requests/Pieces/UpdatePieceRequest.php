<?php

declare(strict_types=1);

namespace App\Http\Requests\Pieces;

use App\Models\Piece;

/**
 * Actualización parcial: mismas reglas que StorePieceRequest, pero ningún campo es
 * obligatorio. Las listas composers/instruments/tags solo se sincronizan si se envían.
 */
class UpdatePieceRequest extends StorePieceRequest
{
    /**
     * PiecePolicy::update sobre la pieza de la ruta, antes de validar.
     */
    public function authorize(): bool
    {
        $piece = $this->route('piece');

        return $piece instanceof Piece && ($this->user()?->can('update', $piece) ?? false);
    }

    /**
     * @return list<string>
     */
    protected function titleRules(): array
    {
        return ['sometimes', 'required', 'string', 'max:255'];
    }
}
