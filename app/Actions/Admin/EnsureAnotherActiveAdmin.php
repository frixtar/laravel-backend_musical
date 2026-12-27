<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Garantiza que el sistema conserve al menos un administrador activo cuando un
 * administrador activo deja de serlo (desactivación o pérdida del rol admin).
 *
 * Debe llamarse dentro de una transacción. Toda operación que pueda quitar un
 * administrador bloquea primero la fila del rol admin: un candado estable que no
 * depende de las filas que se modifican. Bloquear solo las filas de users no basta:
 * quitar el rol cambia model_has_roles y deja intacta la fila del usuario, y en
 * READ COMMITTED la consulta que esperaba seguiría contando al administrador recién
 * degradado. Tras obtener el candado se relee el objetivo y se cuenta en sentencias
 * nuevas, que ya ven lo confirmado por la petición anterior.
 */
final class EnsureAnotherActiveAdmin
{
    /**
     * Serializa las operaciones que pueden quitar administradores y recarga el
     * objetivo (estado y roles) con lo ya confirmado. Idempotente dentro de la
     * misma transacción.
     */
    public function lock(User $target): void
    {
        Role::query()
            ->where('name', RoleName::Admin->value)
            ->lockForUpdate()
            ->get();

        $target->refresh();
        $target->unsetRelation('roles');
    }

    /**
     * @throws ValidationException si $target es el último administrador activo
     */
    public function check(User $target, string $field, string $message): void
    {
        $this->lock($target);

        if (! $target->is_active || ! $target->hasRole(RoleName::Admin->value)) {
            return;
        }

        $anotherActiveAdmin = User::query()
            ->whereKeyNot($target->getKey())
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', RoleName::Admin->value))
            ->exists();

        if (! $anotherActiveAdmin) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
