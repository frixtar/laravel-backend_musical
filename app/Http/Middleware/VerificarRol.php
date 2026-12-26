<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerificarRol
{
    /**
     * Permite el acceso solo a usuarios con alguno de los roles indicados.
     *
     * Uso: ->middleware('rol:administrador') o ->middleware('rol:administrador,maestro')
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_unless($user !== null && $user->tieneRol(...$roles), 403);

        return $next($request);
    }
}
