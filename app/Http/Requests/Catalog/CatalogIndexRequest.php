<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtros comunes de los listados de catálogo: ?search=...&per_page=...
 */
class CatalogIndexRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 50;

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
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * Término de búsqueda listo para ILIKE, con % y _ escapados.
     */
    public function searchPattern(): ?string
    {
        $search = trim($this->string('search')->toString());

        if ($search === '') {
            return null;
        }

        return '%'.addcslashes($search, '%_\\').'%';
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }

    /**
     * Parámetros que distinguen un listado de otro en la caché.
     *
     * @return array<string, scalar|null>
     */
    public function cacheParams(): array
    {
        return [
            'search' => $this->searchPattern(),
            'per_page' => $this->perPage(),
            'page' => $this->integer('page', 1),
        ];
    }
}
