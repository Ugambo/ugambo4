<?php

namespace App\Support;

use App\Enums\Rank;
use App\Models\User;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step sign-in with an authenticator app (TOTP, RFC 6238: 6 digits, 30 seconds). The secret is kept
 * encrypted; a code is accepted once (the last time step used is kept) and within one step either side
 * for clock drift. Eight one-time recovery codes are shown once and kept only as hashes.
 */
class TwoFactor
{
    public const RECOVERY_CODES = 8;

    private static function engine(): Google2FA
    {
        $g = new Google2FA;
        $g->setWindow(1);

        return $g;
    }

    public static function isOn(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && filled($user->two_factor_secret);
    }

    /** Whether this user must have it (when enforced): the ranks in config, and Super Admins. */
    public static function isRequiredFor(User $user): bool
    {
        if (! config('eoffice.two_factor_enforce')) {
            return false;
        }
        $ranks = config('eoffice.two_factor_ranks', []);

        return ($user->rank instanceof Rank && in_array($user->rank->value, $ranks, true)) || $user->hasRole(Roles::SUPER_ADMIN);
    }

    /** Whether the rank or role would require it once enforced (shown on screens even when not enforced). */
    public static function isExpectedOf(User $user): bool
    {
        return ($user->rank instanceof Rank && in_array($user->rank->value, config('eoffice.two_factor_ranks', []), true)) || $user->hasRole(Roles::SUPER_ADMIN);
    }

    public static function newSecret(): string
    {
        return self::engine()->generateSecretKey(32);
    }

    /** The secret grouped in fours, for typing into the app by hand. */
    public static function readable(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    public static function qrDataUri(User $user, string $secret): string
    {
        $issuer = config('app.name', 'KTIRS e-Office');
        $uri = self::engine()->getQRCodeUrl($issuer, $user->staff_id ?: $user->email, $secret);

        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => true,
            'scale' => 5,
            'quietzoneSize' => 2,
        ])))->render($uri);
    }

    /** Checks a code against a secret not yet saved (while setting up). @return int|null the code's time step, or null if wrong */
    public static function verifyNew(string $secret, string $code): ?int
    {
        $code = self::digits($code);
        $step = strlen($code) === 6 ? self::engine()->verifyKeyNewer($secret, $code, 0) : false;

        return is_int($step) ? $step : null;
    }

    /** Checks a code for a user, refusing one already used; on success the step is recorded. */
    public static function verify(User $user, string $code): bool
    {
        $code = self::digits($code);
        if (strlen($code) !== 6 || ! self::isOn($user)) {
            return false;
        }
        // With a previous step given (0 when none), the matching step is returned: codes at or before it are refused
        $step = self::engine()->verifyKeyNewer($user->two_factor_secret, $code, (int) $user->two_factor_last_step);
        if (! is_int($step)) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->saveQuietly();

        return true;
    }

    /** Turns it on: saves the secret and returns fresh recovery codes (to show once). @return string[] */
    public static function enable(User $user, string $secret, ?int $usedStep = null): array
    {
        $codes = self::freshCodes();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map(fn ($c) => Hash::make($c), $codes),
            'two_factor_confirmed_at' => now(),
            // The code typed to turn it on cannot then be used again to sign in
            'two_factor_last_step' => $usedStep,
        ])->saveQuietly();

        return $codes;
    }

    /** @return string[] new recovery codes; the old ones stop working */
    public static function regenerateCodes(User $user): array
    {
        $codes = self::freshCodes();
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn ($c) => Hash::make($c), $codes)])->saveQuietly();

        return $codes;
    }

    /** Uses up a recovery code if it matches one not yet used. */
    public static function useRecoveryCode(User $user, string $code): bool
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        if (strlen($code) !== 10 || ! self::isOn($user)) {
            return false;
        }
        $hashes = $user->two_factor_recovery_codes ?? [];
        foreach ($hashes as $i => $hash) {
            if (Hash::check($code, $hash)) {
                unset($hashes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->saveQuietly();

                return true;
            }
        }

        return false;
    }

    public static function codesLeft(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    public static function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->saveQuietly();
    }

    /** Shown as XXXXX-XXXXX; stored and checked without the dash. */
    public static function display(string $code): string
    {
        return substr($code, 0, 5).'-'.substr($code, 5);
    }

    /** @return string[] */
    private static function freshCodes(): array
    {
        // No 0/O or 1/I/L, so a printed code cannot be misread
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

        return array_map(fn () => implode('', array_map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 10))), range(1, self::RECOVERY_CODES));
    }

    private static function digits(string $code): string
    {
        return Str::of($code)->replaceMatches('/\D/', '')->toString();
    }
}
