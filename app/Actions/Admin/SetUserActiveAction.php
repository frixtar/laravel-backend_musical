<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Activa o desactiva una cuenta. Al desactivarla revoca todos sus tokens, así
 * la sesión se corta de inmediato y no solo en la siguiente comprobación.
 * Nunca deja el sistema sin un administrador activo.
 */
final class SetUserActiveAction
{
    public function __construct(private readonly EnsureAnotherActiveAdmin $ensureAnotherActiveAdmin) {}

    /**
     * @throws ValidationException si el usuario intenta desactivarse a sí mismo
     *                             o si es el último administrador activo
     */
    public function execute(User $target, bool $active, User $actor): User
    {
        if (! $active && $target->is($actor)) {
            throw ValidationException::withMessages([
                'is_active' => 'No puedes desactivar tu propia cuenta.',
            ]);
        }

        return DB::transaction(function () use ($target, $active): User {
            if (! $active) {
                $this->ensureAnotherActiveAdmin->check(
                    $target,
                    'is_active',
                    'No se puede desactivar al último administrador activo.',
                );
            }

            $target->is_active = $active;
            $target->save();

            if (! $active) {
                $target->tokens()->delete();
            }

            return $target;
        });
    }
}
