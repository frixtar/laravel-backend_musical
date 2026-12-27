<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Registra un usuario con el rol mínimo (reader) y emite su primer token.
 */
final class RegisterUserAction
{
    /**
     * @return array{user: User, token: string}
     */
    public function execute(string $name, string $email, string $password, string $deviceName): array
    {
        return DB::transaction(function () use ($name, $email, $password, $deviceName): array {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            $user->assignRole(RoleName::Reader->value);

            return [
                'user' => $user,
                'token' => $user->createToken($deviceName)->plainTextToken,
            ];
        });
    }
}
