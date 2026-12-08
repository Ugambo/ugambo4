<?php

namespace App\Http\Middleware;

use App\Support\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Where two-step sign-in is required (the ranks in EOFFICE_TWO_FACTOR_RANKS, by default everyone, and Super Admins), nothing else opens until it is set up. */
class RequireTwoFactor
{
    private const ALLOWED = ['profile.two-factor', 'profile.two-factor.*', 'password.force', 'password.force.update', 'password.confirm', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $request->routeIs(...self::ALLOWED) && TwoFactor::isRequiredFor($user) && ! TwoFactor::isOn($user)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Set up two-step sign-in first.'], 403)
                : redirect()->route('profile.two-factor')->with('warning', 'Your post requires two-step sign-in. Set it up now to continue.');
        }

        return $next($request);
    }
}
