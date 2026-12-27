<?php

declare(strict_types=1);

namespace App\Http\Requests\Pieces;

use App\Enums\PieceStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPieceRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 20;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', Rule::enum(PieceStatus::class)],
            'genre_id' => ['sometimes', 'integer'],
            'composer_id' => ['sometimes', 'integer'],
            'instrument_id' => ['sometimes', 'integer'],
            'tag_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * Patrón ILIKE para el título (usa el índice trigram idx_pieces_title_trgm).
     */
    public function searchPattern(): ?string
    {
        $search = trim($this->string('search')->toString());

        return $search === '' ? null : '%'.addcslashes($search, '%_\\').'%';
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }
}
