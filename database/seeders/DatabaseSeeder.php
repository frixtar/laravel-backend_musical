<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleAndPermissionSeeder::class);

        // Usuarios de demostración con contraseña "password": nunca en producción.
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        foreach (RoleName::cases() as $role) {
            if (User::where('email', "{$role->value}@example.com")->exists()) {
                continue;
            }

            User::factory()->withRole($role)->create([
                'name' => ucfirst($role->value),
                'email' => "{$role->value}@example.com",
            ]);
        }
    }
}
