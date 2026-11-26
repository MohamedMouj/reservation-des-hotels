<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $roles = $roles ?: [User::ROLE_ADMIN];

        if (!$user || !in_array($user->role, $roles, true)) {
            return response()->json(['message' => 'Accès refusé pour cette action.'], 403);
        }

        return $next($request);
    }
}
