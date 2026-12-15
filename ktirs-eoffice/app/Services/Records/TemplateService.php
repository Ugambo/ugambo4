<?php

namespace App\Services\Records;

use App\Models\Document;
use App\Models\LetterTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Support\HrAccess;

/**
 * Fills a standard letter or memo for the person writing it. Fields in curly
 * brackets ({date}, {author} …) are filled in; blanks in double square
 * brackets ([[name of company]]) are left for the writer, and a document
 * with blanks still in it cannot be sent.
 */
class TemplateService
{
    /** Field => what it is filled with, for the help text on the template form. */
    public const FIELDS = [
        '{date}' => "Today's date, e.g. 15 December 2026",
        '{author}' => 'Name of the person it is written for',
        '{author_designation}' => 'Their designation (or rank)',
        '{unit}' => 'Their department or unit',
        '{office}' => 'Their directorate',
        '{organisation}' => 'The Service\'s name (from Settings)',
        '{org_short}' => 'The Service\'s short name',
        '{chairman}' => 'Name of the Executive Chairman',
    ];

    public const BLANK_PATTERN = '/\[\[[^\]]{1,120}\]\]/u';

    /** @return array<string,string> */
    public function values(User $author): array
    {
        return [
            '{date}' => today()->format('j F Y'),
            '{author}' => $author->name,
            '{author_designation}' => $author->designation ?: $author->rank->label(),
            '{unit}' => (string) ($author->department?->name ?? ''),
            '{office}' => (string) ($author->directorate?->name ?? ''),
            '{organisation}' => (string) Setting::get('org_name'),
            '{org_short}' => (string) Setting::get('org_short_name'),
            '{chairman}' => (string) (HrAccess::chairman()?->name ?? ''),
        ];
    }

    /** Puts the template's type, subject, text and letter details on a new (unsaved) document. */
    public function apply(LetterTemplate $template, Document $doc, User $author): Document
    {
        $values = $this->values($author);
        $doc->type = $template->document_type;
        $doc->subject = strtr($template->subject, $values);
        $doc->body = strtr($template->body, array_map(fn ($v) => e($v), $values));
        if ($template->meta) {
            $doc->meta = array_merge($doc->meta ?? [], array_map(fn ($v) => is_string($v) ? strtr($v, $values) : $v, $template->meta));
        }

        return $doc;
    }

    /** The blanks still to be filled in a subject or text. @return string[] */
    public static function blanks(?string ...$texts): array
    {
        $found = [];
        foreach ($texts as $text) {
            if ($text && preg_match_all(self::BLANK_PATTERN, html_entity_decode(strip_tags($text)), $m)) {
                array_push($found, ...$m[0]);
            }
        }

        return array_values(array_unique($found));
    }
}
