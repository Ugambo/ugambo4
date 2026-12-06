<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Signing needs the signer to prove it is them: their 6-digit signing PIN or
 * their password. Five wrong tries block signing for 15 minutes.
 */
final class SigningGuard
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 900;

    /** @return string how the signer was verified: "pin" or "password" */
    public static function check(User $user, ?string $secret, string $field = 'signing_secret'): string
    {
        $key = 'signing:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            throw ValidationException::withMessages([$field => "Too many wrong attempts. Signing is blocked for {$minutes} more minute(s)."]);
        }

        $secret = (string) $secret;
        $method = null;
        if ($secret !== '' && $user->signing_pin && preg_match('/^\d{6}$/', $secret) && Hash::check($secret, $user->signing_pin)) {
            $method = 'pin';
        } elseif ($secret !== '' && Hash::check($secret, $user->password)) {
            $method = 'password';
        }

        if (! $method) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
            activity('auth')->causedBy($user)->event('signing_failed')
                ->withProperties(['ip' => request()->ip()])->log('Wrong PIN/password when signing');

            throw ValidationException::withMessages([$field => 'That PIN or password is not correct.']);
        }

        RateLimiter::clear($key);

        return $method;
    }

    public static function isWeakPin(string $pin): bool
    {
        return count(array_unique(str_split($pin))) === 1
            || str_contains('0123456789', $pin)
            || str_contains('9876543210', $pin);
    }
}
