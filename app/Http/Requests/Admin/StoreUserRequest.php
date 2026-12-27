<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\RoleName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Alta de un usuario por un administrador:
 * { "name", "email", "password", "password_confirmation", "roles": ["reader"], "is_active": true }.
 * La contraseña inicial la elige el administrador y sigue las reglas del registro público.
 */
class StoreUserRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
            'roles' => ['sometimes', 'array', 'min:1', 'max:4'],
            'roles.*' => ['required', 'distinct', Rule::enum(RoleName::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }

        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * Sin roles explícitos, el usuario nace con el mínimo (reader), como en el registro.
     *
     * @return list<RoleName>
     */
    public function roles(): array
    {
        /** @var list<string> $roles */
        $roles = $this->validated('roles', [RoleName::Reader->value]);

        return array_values(array_map(static fn (string $role): RoleName => RoleName::from($role), $roles));
    }

    public function isActive(): bool
    {
        return $this->boolean('is_active', true);
    }
}
