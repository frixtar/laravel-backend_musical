<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloquea a usuarios desactivados (users.is_active = false) aunque conserven un token válido.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user instanceof User && ! $user->is_active, 403, 'Esta cuenta está desactivada.');

        return $next($request);
    }
}
