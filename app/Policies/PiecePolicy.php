<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\PieceStatus;
use App\Models\Piece;
use App\Models\User;

/**
 * Autorización de piezas combinando permisos Spatie y propiedad:
 *   - *-any: sobre cualquier pieza.
 *   - *-own: solo piezas propias (created_by) en draft o pending_review.
 */
class PiecePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->has($user, PermissionName::PieceView);
    }

    /**
     * Publicadas: cualquiera con piece:view. No publicadas: el autor o quien
     * revisa/edita cualquier pieza. El listado (SearchPiecesAction) es más
     * estricto: sin piece:approve solo muestra piezas publicadas.
     */
    public function view(User $user, Piece $piece): bool
    {
        if (! $this->has($user, PermissionName::PieceView)) {
            return false;
        }

        return $piece->status === PieceStatus::Published
            || $piece->isOwnedBy($user)
            || $this->has($user, PermissionName::PieceUpdateAny)
            || $this->has($user, PermissionName::PieceApprove);
    }

    public function create(User $user): bool
    {
        return $this->has($user, PermissionName::PieceCreate);
    }

    public function update(User $user, Piece $piece): bool
    {
        return $this->has($user, PermissionName::PieceUpdateAny)
            || ($this->has($user, PermissionName::PieceUpdateOwn) && $this->ownsEditable($user, $piece));
    }

    public function delete(User $user, Piece $piece): bool
    {
        return $this->has($user, PermissionName::PieceDeleteAny)
            || ($this->has($user, PermissionName::PieceDeleteOwn) && $this->ownsEditable($user, $piece));
    }

    public function approve(User $user, Piece $piece): bool
    {
        return $this->has($user, PermissionName::PieceApprove);
    }

    /**
     * Archivar es una decisión editorial: mismo permiso que aprobar.
     */
    public function archive(User $user, Piece $piece): bool
    {
        return $this->has($user, PermissionName::PieceApprove);
    }

    /**
     * Subir archivos equivale a editar la pieza.
     */
    public function uploadFile(User $user, Piece $piece): bool
    {
        return $this->update($user, $piece);
    }

    private function ownsEditable(User $user, Piece $piece): bool
    {
        return $piece->isOwnedBy($user)
            && in_array($piece->status, Piece::ownerEditableStatuses(), true);
    }

    private function has(User $user, PermissionName $permission): bool
    {
        return $user->checkPermissionTo($permission->value);
    }
}
