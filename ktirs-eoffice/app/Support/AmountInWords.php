<?php

namespace App\Support;

/**
 * Sums of money in words, as written on payment vouchers and cheques:
 * 106,425 → ONE HUNDRED AND SIX THOUSAND FOUR HUNDRED AND TWENTY FIVE NAIRA ONLY.
 */
class AmountInWords
{
    private const ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven',
        'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    private const SCALES = ['', 'thousand', 'million', 'billion', 'trillion'];

    public static function naira(float|int|string|null $amount): string
    {
        $kobo = (int) round(((float) $amount) * 100);
        $naira = intdiv($kobo, 100);
        $kobo %= 100;

        $words = $naira > 0 ? self::words($naira).' naira' : '';
        if ($kobo > 0) {
            $words .= ($words !== '' ? ', ' : '').self::words($kobo).' kobo';
        }

        return mb_strtoupper(($words !== '' ? $words : 'zero naira').' only');
    }

    /** Whole numbers in British English: 1,005 → one thousand and five. */
    public static function words(int $number): string
    {
        if ($number === 0) {
            return 'zero';
        }
        $groups = [];
        for ($scale = 0; $number > 0; $scale++, $number = intdiv($number, 1000)) {
            $groups[$scale] = $number % 1000;
        }

        $parts = [];
        foreach (array_reverse($groups, true) as $scale => $group) {
            if ($group === 0) {
                continue;
            }
            // "one thousand and five": the last group takes "and" when it has no hundreds and something comes before it
            $text = self::hundreds($group);
            if ($scale === 0 && $group < 100 && $parts !== []) {
                $text = 'and '.$text;
            }
            $parts[] = trim($text.' '.self::SCALES[$scale]);
        }

        return implode(' ', $parts);
    }

    private static function hundreds(int $n): string
    {
        $h = intdiv($n, 100);
        $rest = $n % 100;
        $text = $h ? self::ONES[$h].' hundred' : '';
        if ($rest) {
            $text .= ($text !== '' ? ' and ' : '').($rest < 20 ? self::ONES[$rest] : trim(self::TENS[intdiv($rest, 10)].' '.self::ONES[$rest % 10]));
        }

        return $text;
    }
}
