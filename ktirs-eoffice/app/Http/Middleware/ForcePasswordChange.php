<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Until a user replaces their issued password, they can only change it or sign out. */
class ForcePasswordChange
{
    private const ALLOWED = ['password.force', 'password.force.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password && ! $request->routeIs(...self::ALLOWED)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'You must change your password first.'], 403)
                : redirect()->route('password.force');
        }

        return $next($request);
    }
}
