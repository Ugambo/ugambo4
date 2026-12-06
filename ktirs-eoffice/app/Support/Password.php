<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password as PasswordRule;

final class Password
{
    /** Password policy: at least 8 characters, upper and lower case, and a number. */
    public static function rule(): PasswordRule
    {
        return PasswordRule::min(8)->mixedCase()->numbers();
    }

    /** A random password that satisfies the policy (no look-alike characters). */
    public static function generate(int $length = 12): string
    {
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
