<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Admin\CreateUserAction;
use App\Actions\Admin\SetUserActiveAction;
use App\Actions\Admin\SyncUserRolesAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexUsersRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRolesRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Administración de usuarios. Todas las rutas exigen el permiso user:manage.
 */
class AdminUserController extends Controller
{
    /**
     * Roles y permisos precargados: UserResource los lee sin consultas por usuario.
     */
    private const RELATIONS = ['roles.permissions', 'permissions'];

    public function index(IndexUsersRequest $request): AnonymousResourceCollection
    {
        $users = User::query()
            ->with(self::RELATIONS)
            ->when($request->searchPattern(), fn (Builder $query, string $pattern) => $query->where(
                fn (Builder $match) => $match->where('name', 'ilike', $pattern)->orWhere('email', 'ilike', $pattern),
            ))
            ->when($request->role(), fn (Builder $query, $role) => $query->whereHas(
                'roles',
                fn (Builder $roles) => $roles->where('name', $role->value),
            ))
            ->when($request->isActive() !== null, fn (Builder $query) => $query->where('is_active', $request->isActive()))
            ->orderBy('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return UserResource::collection($users);
    }

    /**
     * Alta de una cuenta con la contraseña inicial que elige el administrador.
     */
    public function store(StoreUserRequest $request, CreateUserAction $action): JsonResponse
    {
        $user = $action->execute(
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->roles(),
            $request->isActive(),
        );

        return (new UserResource($user->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user, SetUserActiveAction $action): UserResource
    {
        $user = $action->execute($user, $request->isActive(), $this->actor($request));

        return new UserResource($user->load(self::RELATIONS));
    }

    public function updateRoles(UpdateUserRolesRequest $request, User $user, SyncUserRolesAction $action): UserResource
    {
        $user = $action->execute($user, $request->roles(), $this->actor($request));

        return new UserResource($user->load(self::RELATIONS));
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
