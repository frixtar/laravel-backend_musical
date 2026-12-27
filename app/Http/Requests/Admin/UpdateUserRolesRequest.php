<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\RoleName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Reemplaza los roles del usuario: { "roles": ["librarian"] }.
 */
class UpdateUserRolesRequest extends FormRequest
{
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
            'roles' => ['required', 'array', 'min:1', 'max:4'],
            'roles.*' => ['required', 'distinct', Rule::enum(RoleName::class)],
        ];
    }

    /**
     * @return list<RoleName>
     */
    public function roles(): array
    {
        /** @var list<string> $roles */
        $roles = $this->validated('roles');

        return array_values(array_map(static fn (string $role): RoleName => RoleName::from($role), $roles));
    }
}
