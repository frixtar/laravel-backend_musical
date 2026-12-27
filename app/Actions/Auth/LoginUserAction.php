<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Valida credenciales y emite un token Sanctum. Rechaza cuentas desactivadas.
 */
final class LoginUserAction
{
    public function __construct(private readonly IssueAccessTokenAction $issueToken) {}

    /**
     * @return array{user: User, token: string, expires_at: CarbonInterface|null}
     *
     * @throws ValidationException
     */
    public function execute(string $email, string $password, string $deviceName): array
    {
        $user = User::where('email', $email)->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Esta cuenta está desactivada.'],
            ]);
        }

        return ['user' => $user, ...$this->issueToken->execute($user, $deviceName)];
    }
}
