<?php

declare(strict_types=1);

namespace App\Enums;

enum PermissionName: string
{
    case PieceView = 'piece:view';
    case PieceCreate = 'piece:create';
    case PieceUpdateOwn = 'piece:update-own';
    case PieceUpdateAny = 'piece:update-any';
    case PieceApprove = 'piece:approve';
    case PieceDeleteOwn = 'piece:delete-own';
    case PieceDeleteAny = 'piece:delete-any';
    case UserManage = 'user:manage';
}
