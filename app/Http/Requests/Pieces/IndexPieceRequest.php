<?php

declare(strict_types=1);

namespace App\Http\Requests\Pieces;

use App\Actions\Pieces\PieceSearchCriteria;
use App\Enums\PieceFileType;
use App\Enums\PieceStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Parámetros del buscador GET /api/v1/pieces.
 */
class IndexPieceRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 20;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * `search` (Fase B2) se mantiene como alias obsoleto de `q`.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('q') && $this->has('search')) {
            $this->merge(['q' => $this->input('search')]);
        }

        if (is_string($this->input('q'))) {
            $this->merge(['q' => trim($this->input('q'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxYear = (int) now()->format('Y');

        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'status' => ['sometimes', Rule::enum(PieceStatus::class)],
            'genre_id' => ['sometimes', 'integer', 'min:1'],
            'composer_id' => ['sometimes', 'integer', 'min:1'],
            'instrument_id' => ['sometimes', 'integer', 'min:1'],
            'tag_id' => ['sometimes', 'integer', 'min:1'],
            'difficulty_level' => ['sometimes', 'string', 'max:30'],
            'musical_key' => ['sometimes', 'string', 'max:50'],
            'year_from' => ['sometimes', 'integer', 'between:1,'.$maxYear],
            // gte solo si llega year_from: si no, la regla falla con year_to solo.
            'year_to' => ['sometimes', 'integer', 'between:1,'.$maxYear, ...($this->filled('year_from') ? ['gte:year_from'] : [])],
            'file_type' => ['sometimes', Rule::enum(PieceFileType::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function toCriteria(): PieceSearchCriteria
    {
        $q = $this->validated('q');

        return new PieceSearchCriteria(
            q: is_string($q) && $q !== '' ? $q : null,
            status: $this->filled('status') ? PieceStatus::from($this->string('status')->toString()) : null,
            genreId: $this->optionalInt('genre_id'),
            composerId: $this->optionalInt('composer_id'),
            instrumentId: $this->optionalInt('instrument_id'),
            tagId: $this->optionalInt('tag_id'),
            difficultyLevel: $this->filled('difficulty_level') ? $this->string('difficulty_level')->toString() : null,
            musicalKey: $this->filled('musical_key') ? $this->string('musical_key')->toString() : null,
            yearFrom: $this->optionalInt('year_from'),
            yearTo: $this->optionalInt('year_to'),
            fileType: $this->filled('file_type') ? PieceFileType::from($this->string('file_type')->toString()) : null,
            perPage: $this->integer('per_page', self::DEFAULT_PER_PAGE),
        );
    }

    private function optionalInt(string $key): ?int
    {
        return $this->filled($key) ? $this->integer($key) : null;
    }
}
