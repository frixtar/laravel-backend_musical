<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Garantiza que el sistema conserve al menos un administrador activo cuando un
 * administrador activo deja de serlo (desactivación o pérdida del rol admin).
 *
 * Debe llamarse dentro de una transacción: bloquea las filas de todos los
 * administradores activos (incluido el afectado), así dos peticiones simultáneas
 * sobre administradores distintos se serializan y la segunda ve el cambio de la primera.
 */
final class EnsureAnotherActiveAdmin
{
    /**
     * @throws ValidationException si $target es el último administrador activo
     */
    public function check(User $target, string $field, string $message): void
    {
        if (! $target->is_active || ! $target->hasRole(RoleName::Admin->value)) {
            return;
        }

        $activeAdminIds = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', RoleName::Admin->value))
            ->lockForUpdate()
            ->pluck('id');

        if ($activeAdminIds->reject(fn (int $id): bool => $id === $target->id)->isEmpty()) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
