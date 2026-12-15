<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            if ($roles === [User::ROLE_SUPER_ADMIN]) {
                abort(404);
            }

            abort(403, 'Kamu tidak punya akses ke halaman ini.');
        }

        return $next($request);
    }
}