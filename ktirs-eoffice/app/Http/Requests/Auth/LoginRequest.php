<?php

namespace App\Http\Requests\Auth;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign in with an email address or a staff ID.
 * After 5 failed attempts on one account the account is locked for 15 minutes.
 * A wider per-IP limit stops one machine trying many accounts.
 */
class LoginRequest extends FormRequest
{
    private const IP_MAX_ATTEMPTS = 30;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['login' => 'email or staff ID'];
    }

    /** Checks the password; returns the user without signing in (the controller asks for a code first if needed). */
    public function authenticate(): User
    {
        $this->ensureIsNotRateLimited();

        $login = trim((string) $this->input('login'));
        $field = str_contains($login, '@') ? 'email' : 'staff_id';
        $credentials = [$field => $login, 'password' => (string) $this->input('password')];

        $user = User::where($field, $login)->first();

        // Check the password before revealing anything about the account's state
        if (! $user || ! Auth::validate($credentials)) {
            $this->recordFailure();
            event(new Failed('web', $user, ['login' => $login]));

            throw ValidationException::withMessages(['login' => trans('auth.failed')]);
        }

        if (! $user->is_active) {
            $this->recordFailure();
            event(new Failed('web', $user, ['login' => $login, 'reason' => 'inactive']));

            throw ValidationException::withMessages([
                'login' => 'This account has been deactivated. Please contact ICT.',
            ]);
        }

        RateLimiter::clear($this->accountKey());

        return $user;
    }

    public function ensureIsNotRateLimited(): void
    {
        $maxAttempts = (int) Setting::get('login_max_attempts', 5);
        $accountLimited = RateLimiter::tooManyAttempts($this->accountKey(), $maxAttempts);
        $ipLimited = RateLimiter::tooManyAttempts($this->ipKey(), self::IP_MAX_ATTEMPTS);

        if (! $accountLimited && ! $ipLimited) {
            return;
        }

        event(new Lockout($this));

        $seconds = max(
            $accountLimited ? RateLimiter::availableIn($this->accountKey()) : 0,
            $ipLimited ? RateLimiter::availableIn($this->ipKey()) : 0,
        );

        throw ValidationException::withMessages([
            'login' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
        ]);
    }

    private function recordFailure(): void
    {
        $decay = 60 * (int) Setting::get('login_lockout_minutes', 15);
        RateLimiter::hit($this->accountKey(), $decay);
        RateLimiter::hit($this->ipKey(), $decay);
    }

    public function accountKey(): string
    {
        return 'login:'.Str::transliterate(Str::lower(trim((string) $this->input('login'))));
    }

    public function ipKey(): string
    {
        return 'login-ip:'.$this->ip();
    }
}
