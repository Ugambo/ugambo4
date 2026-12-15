<?php

namespace App\Support;

use App\Services\Records\GlobalSearch;

/** Escapes a search snippet and marks the words searched for. */
final class SearchHighlight
{
    public static function mark(string $text, string $term): string
    {
        $html = e($text);
        $words = array_map(fn ($w) => preg_quote(e($w), '/'), GlobalSearch::words($term));
        if (! $words) {
            return $html;
        }

        return preg_replace('/('.implode('|', $words).')/iu', '<mark class="rounded bg-gold-100 px-0.5">$1</mark>', $html) ?? $html;
    }
}
