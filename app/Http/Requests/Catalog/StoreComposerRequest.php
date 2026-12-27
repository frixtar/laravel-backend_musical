<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreComposerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Columnas SMALLINT: se limitan a un rango histórico razonable.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxYear = (int) now()->format('Y');

        return [
            'full_name' => ['required', 'string', 'max:255'],
            'birth_year' => ['sometimes', 'nullable', 'integer', 'between:500,'.$maxYear],
            'death_year' => ['sometimes', 'nullable', 'integer', 'between:500,'.$maxYear, 'gte:birth_year'],
            'nationality' => ['sometimes', 'nullable', 'string', 'max:100'],
            'era' => ['sometimes', 'nullable', 'string', 'max:100'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }
}
