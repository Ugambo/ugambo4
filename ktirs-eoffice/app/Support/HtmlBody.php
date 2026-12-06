<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Cleans editor (Trix) HTML down to safe formatting before it is stored. */
final class HtmlBody
{
    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $config = (new HtmlSanitizerConfig)
            ->allowElement('div')->allowElement('p')->allowElement('br')
            ->allowElement('strong')->allowElement('b')->allowElement('em')->allowElement('i')
            ->allowElement('u')->allowElement('del')->allowElement('s')
            ->allowElement('h1')->allowElement('h2')->allowElement('h3')
            ->allowElement('ul')->allowElement('ol')->allowElement('li')
            ->allowElement('blockquote')->allowElement('pre')
            ->allowElement('table')->allowElement('thead')->allowElement('tbody')->allowElement('tr')->allowElement('th')->allowElement('td')
            ->allowElement('a', ['href'])
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(200_000);

        return trim((new HtmlSanitizer($config))->sanitize($html));
    }

    /** Plain text, for checks such as "body is not empty". */
    public static function plain(?string $html): string
    {
        return trim(html_entity_decode(strip_tags(str_replace(['<br>', '</div>', '</p>'], ["\n", "\n", "\n"], (string) $html))));
    }
}
