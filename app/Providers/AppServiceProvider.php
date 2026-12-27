<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Fuera de producción, los N+1 (lazy loading) y las lecturas de columnas no
        // seleccionadas lanzan excepción, así los detectan los tests y el desarrollo.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());

        // Limita los intentos de login/registro por email + IP para frenar fuerza bruta.
        RateLimiter::for('auth', static function (Request $request): Limit {
            $email = Str::lower((string) $request->input('email'));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        // Límite general de la API (grupo "api"): por usuario autenticado con un
        // token válido o, si no lo hay, por IP. El guard sanctum se consulta
        // directamente porque este middleware corre antes que auth:sanctum.
        RateLimiter::for('api', static function (Request $request): Limit {
            $user = $request->user('sanctum');
            $key = $user instanceof User ? 'user:'.$user->getKey() : 'ip:'.$request->ip();

            return Limit::perMinute(max(1, (int) config('biblioteca.rate_limit.api_per_minute')))->by($key);
        });
    }
}
