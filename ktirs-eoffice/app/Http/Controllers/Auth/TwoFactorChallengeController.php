<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The second step of signing in: after the password, the 6-digit code from the authenticator app (or a
 * recovery code). The password step holds for 5 minutes; 5 wrong codes lock the account for 15 minutes.
 */
class TwoFactorChallengeController extends Controller
{
    public const PENDING = 'two_factor.pending';

    private const TTL_SECONDS = 300;

    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return $this->restart($request);
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return $this->restart($request);
        }
        $data = $request->validate(['code' => ['nullable', 'string', 'max:20'], 'recovery_code' => ['nullable', 'string', 'max:30']]);
        $key = 'two-factor:'.$user->id;
        $max = (int) Setting::get('login_max_attempts', 5);
        if (RateLimiter::tooManyAttempts($key, $max)) {
            $request->session()->forget(self::PENDING);
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Try again in '.ceil(RateLimiter::availableIn($key) / 60).' minutes.'])
                ->redirectTo(route('login'));
        }

        $recovery = filled($data['recovery_code'] ?? null);
        $ok = $recovery ? TwoFactor::useRecoveryCode($user, $data['recovery_code']) : TwoFactor::verify($user, (string) ($data['code'] ?? ''));
        if (! $ok) {
            RateLimiter::hit($key, 60 * (int) Setting::get('login_lockout_minutes', 15));
            event(new Failed('web', $user, ['login' => $user->staff_id, 'reason' => $recovery ? 'wrong recovery code' : 'wrong two-step code']));
            $field = $recovery ? 'recovery_code' : 'code';

            throw ValidationException::withMessages([$field => $recovery ? 'That recovery code is not valid or was already used.' : 'That code is not right. Check the time on your phone and try the newest code.']);
        }

        RateLimiter::clear($key);
        $request->session()->forget(self::PENDING);
        Auth::login($user);
        $request->session()->regenerate();
        if ($recovery) {
            $left = TwoFactor::codesLeft($user);
            activity('auth')->causedBy($user)->performedOn($user)->event('recovery_code_used')
                ->withProperties(['ip' => $request->ip(), 'codes_left' => $left])->log('Signed in with a recovery code');
            session()->flash('warning', 'You signed in with a recovery code. '.$left.' left. If you have lost your phone, move two-step sign-in to your new phone in My profile.');
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PENDING);

        return redirect()->route('login');
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::PENDING);
        if (! is_array($pending) || now()->timestamp - (int) ($pending['at'] ?? 0) > self::TTL_SECONDS) {
            return null;
        }
        $user = User::find($pending['id'] ?? 0);

        return $user && $user->is_active && TwoFactor::isOn($user) ? $user : null;
    }

    private function restart(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PENDING);

        return redirect()->route('login')->withErrors(['login' => 'Please sign in again.']);
    }
}
