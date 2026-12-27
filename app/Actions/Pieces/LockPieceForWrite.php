<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Models\Piece;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;

/**
 * Relee la pieza con bloqueo de fila y vuelve a aplicar la política sobre esa fila.
 *
 * La autorización de la petición se evalúa sobre el modelo enlazado por la ruta,
 * leído antes de validar o guardar el archivo. Si mientras tanto un moderador
 * publica la pieza, el autor ya no puede editarla; sin esta segunda comprobación
 * la escritura se aplicaría igualmente a la pieza publicada. Aprobar y archivar
 * bloquean la misma fila, así que ambas operaciones se serializan.
 *
 * Debe llamarse dentro de una transacción; la escritura debe hacerse sobre la
 * instancia devuelta, nunca sobre el modelo de la ruta.
 */
final class LockPieceForWrite
{
    /**
     * @throws AuthorizationException si la fila actual ya no permite $ability
     * @throws ModelNotFoundException si la pieza se borró entretanto
     */
    public function execute(User $user, Piece $piece, string $ability): Piece
    {
        $locked = Piece::query()->whereKey($piece->getKey())->lockForUpdate()->firstOrFail();

        Gate::forUser($user)->authorize($ability, $locked);

        return $locked;
    }
}
