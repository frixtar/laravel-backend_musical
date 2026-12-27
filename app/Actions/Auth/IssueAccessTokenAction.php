<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Emite un token Sanctum con caducidad (sanctum.expiration, en minutos). La fecha
 * se guarda en personal_access_tokens.expires_at para que el cliente la conozca;
 * la configuración global la aplica además a cualquier token antiguo.
 */
final class IssueAccessTokenAction
{
    /**
     * @return array{token: string, expires_at: CarbonInterface|null}
     */
    public function execute(User $user, string $deviceName): array
    {
        $minutes = (int) config('sanctum.expiration');
        $expiresAt = $minutes > 0 ? now()->addMinutes($minutes) : null;

        return [
            'token' => $user->createToken($deviceName, ['*'], $expiresAt)->plainTextToken,
            'expires_at' => $expiresAt,
        ];
    }
}
