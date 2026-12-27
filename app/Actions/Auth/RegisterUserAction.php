<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\RoleName;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Registra un usuario con el rol mínimo (reader) y emite su primer token.
 */
final class RegisterUserAction
{
    public function __construct(private readonly IssueAccessTokenAction $issueToken) {}

    /**
     * @return array{user: User, token: string, expires_at: CarbonInterface|null}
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

            return ['user' => $user, ...$this->issueToken->execute($user, $deviceName)];
        });
    }
}
