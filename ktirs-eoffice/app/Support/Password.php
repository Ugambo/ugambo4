<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Validation\Rules\Password as PasswordRule;

final class Password
{
    /** Password policy: at least the set length (8 unless changed in Settings), upper and lower case, and a number. */
    public static function rule(): PasswordRule
    {
        return PasswordRule::min(self::minLength())->mixedCase()->numbers();
    }

    /** The shortest password allowed (Settings → Security), 8 when the settings cannot be read. */
    public static function minLength(): int
    {
        try {
            $length = (int) Setting::get('password_min_length', 8);
        } catch (\Throwable) {
            $length = 8;
        }

        return max(8, min(32, $length));
    }

    /** A random password that satisfies the policy (no look-alike characters). */
    public static function generate(int $length = 12): string
    {
        $length = max($length, self::minLength());
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnpqrstuvwxyz';
        $digits = '23456789';
        $all = $upper.$lower.$digits;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
        ];
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        // Fisher–Yates shuffle with a CSPRNG
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
