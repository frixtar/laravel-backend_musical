<?php

namespace App\Providers;

use App\Models\Permiso;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Permisos por rol: $user->can('ver'), @can('editar'), ->middleware('can:editar')
        foreach ([Permiso::VER, Permiso::EDITAR] as $permiso) {
            Gate::define($permiso, fn (User $user) => $user->tienePermiso($permiso));
        }
    }
}
