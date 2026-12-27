<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\RoleName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros del listado de administración: ?search=&role=&is_active=&per_page=
 */
class IndexUsersRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 20;

    public function authorize(): bool
    {
        // user:manage lo exige el middleware de la ruta.
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'role' => ['sometimes', Rule::enum(RoleName::class)],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * Patrón ILIKE para nombre o email, con % y _ escapados.
     */
    public function searchPattern(): ?string
    {
        $search = trim($this->string('search')->toString());

        return $search === '' ? null : '%'.addcslashes($search, '%_\\').'%';
    }

    public function role(): ?RoleName
    {
        return $this->filled('role') ? RoleName::from($this->string('role')->toString()) : null;
    }

    public function isActive(): ?bool
    {
        return $this->has('is_active') ? $this->boolean('is_active') : null;
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }
}
