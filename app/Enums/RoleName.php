<?php

declare(strict_types=1);

namespace App\Enums;

enum RoleName: string
{
    case Reader = 'reader';
    case Collaborator = 'collaborator';
    case Librarian = 'librarian';
    case Admin = 'admin';

    /**
     * Matriz rol → permisos. Cada rol incluye los permisos del anterior.
     *
     * @return list<PermissionName>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Reader => [
                PermissionName::PieceView,
            ],
            self::Collaborator => [
                PermissionName::PieceView,
                PermissionName::PieceCreate,
                PermissionName::PieceUpdateOwn,
                PermissionName::PieceDeleteOwn,
            ],
            self::Librarian => [
                PermissionName::PieceView,
                PermissionName::PieceCreate,
                PermissionName::PieceUpdateOwn,
                PermissionName::PieceUpdateAny,
                PermissionName::PieceApprove,
                PermissionName::PieceDeleteOwn,
                PermissionName::PieceDeleteAny,
            ],
            self::Admin => PermissionName::cases(),
        };
    }
}
