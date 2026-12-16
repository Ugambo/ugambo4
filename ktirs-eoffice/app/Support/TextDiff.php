<?php

namespace App\Support;

/**
 * A word-by-word comparison of two texts, for showing what changed between two versions of a document. Long texts
 * are compared line by line instead, which keeps the work bounded.
 */
final class TextDiff
{
    private const MAX_CELLS = 2_500_000;

    /**
     * @return list<array{0: 'eq'|'del'|'ins', 1: string}>
     */
    public static function compare(string $old, string $new): array
    {
        $a = self::words($old);
        $b = self::words($new);
        if (count($a) * count($b) > self::MAX_CELLS) {
            $a = self::lines($old);
            $b = self::lines($new);
            if (count($a) * count($b) > self::MAX_CELLS) {
                return [['del', $old], ['ins', $new]];
            }
        }

        return self::merge(self::lcs($a, $b));
    }

    /** True when nothing differs. */
    public static function same(array $diff): bool
    {
        foreach ($diff as [$op]) {
            if ($op !== 'eq') {
                return false;
            }
        }

        return true;
    }

    /** @return array{0: int, 1: int} words taken out, words added */
    public static function counts(array $diff): array
    {
        $out = $in = 0;
        foreach ($diff as [$op, $text]) {
            $n = str_word_count($text) ?: (trim($text) === '' ? 0 : 1);
            if ($op === 'del') {
                $out += $n;
            } elseif ($op === 'ins') {
                $in += $n;
            }
        }

        return [$out, $in];
    }

    /** Words with the space after each kept on the word, so the text joins back as it was. */
    private static function words(string $text): array
    {
        preg_match_all('/\S+\s*|\s+/u', $text, $m);

        return $m[0];
    }

    private static function lines(string $text): array
    {
        preg_match_all('/[^\n]*\n|[^\n]+$/u', $text, $m);

        return $m[0];
    }

    /** @return list<array{0: string, 1: string}> */
    private static function lcs(array $a, array $b): array
    {
        // Common start and end first: most edits touch a small part of the text
        $start = 0;
        while ($start < count($a) && $start < count($b) && $a[$start] === $b[$start]) {
            $start++;
        }
        $endA = count($a);
        $endB = count($b);
        while ($endA > $start && $endB > $start && $a[$endA - 1] === $b[$endB - 1]) {
            $endA--;
            $endB--;
        }
        $midA = array_slice($a, $start, $endA - $start);
        $midB = array_slice($b, $start, $endB - $start);

        $n = count($midA);
        $m = count($midB);
        $len = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $len[$i][$j] = $midA[$i] === $midB[$j] ? $len[$i + 1][$j + 1] + 1 : max($len[$i + 1][$j], $len[$i][$j + 1]);
            }
        }

        $out = array_map(fn ($w) => ['eq', $w], array_slice($a, 0, $start));
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($midA[$i] === $midB[$j]) {
                $out[] = ['eq', $midA[$i]];
                $i++;
                $j++;
            } elseif ($len[$i + 1][$j] >= $len[$i][$j + 1]) {
                $out[] = ['del', $midA[$i++]];
            } else {
                $out[] = ['ins', $midB[$j++]];
            }
        }
        while ($i < $n) {
            $out[] = ['del', $midA[$i++]];
        }
        while ($j < $m) {
            $out[] = ['ins', $midB[$j++]];
        }
        foreach (array_slice($a, $endA) as $w) {
            $out[] = ['eq', $w];
        }

        return $out;
    }

    /** Runs of the same kind joined into one piece. */
    private static function merge(array $ops): array
    {
        $out = [];
        foreach ($ops as [$op, $text]) {
            $last = array_key_last($out);
            if ($last !== null && $out[$last][0] === $op) {
                $out[$last][1] .= $text;
            } else {
                $out[] = [$op, $text];
            }
        }

        return $out;
    }
}
