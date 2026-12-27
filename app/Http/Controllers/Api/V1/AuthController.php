<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\LoginUserAction;
use App\Actions\Auth\LogoutUserAction;
use App\Actions\Auth\RegisterUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterUserAction $action): JsonResponse
    {
        $result = $action->execute(
            name: $request->string('name')->toString(),
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
            deviceName: $request->deviceName(),
        );

        return $this->tokenResponse($result['user'], $result['token'], $result['expires_at'], Response::HTTP_CREATED);
    }

    public function login(LoginRequest $request, LoginUserAction $action): JsonResponse
    {
        $result = $action->execute(
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
            deviceName: $request->deviceName(),
        );

        return $this->tokenResponse($result['user'], $result['token'], $result['expires_at'], Response::HTTP_OK);
    }

    public function logout(Request $request, LogoutUserAction $action): Response
    {
        $action->execute($this->authenticatedUser($request));

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($this->authenticatedUser($request));
    }

    private function tokenResponse(User $user, string $token, ?CarbonInterface $expiresAt, int $status): JsonResponse
    {
        return (new UserResource($user))
            ->additional([
                'meta' => [
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'expires_at' => $expiresAt?->toIso8601String(),
                ],
            ])
            ->response()
            ->setStatusCode($status);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
