<?php

namespace App\Enums;

/**
 * Who may read a file's contents (anyone may still ask the custodian for it):
 * Open: all staff. Restricted: staff of the owning directorate, its Director and
 * supervising ED. Confidential: the Director and supervising ED only (and, for a
 * staff personal file, HR). Always also the custodian, whoever holds the file now,
 * and the Executive Chairman.
 */
enum FileClassification: string
{
    case Open = 'open';
    case Restricted = 'restricted';
    case Confidential = 'confidential';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Restricted => 'Restricted',
            self::Confidential => 'Confidential',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::Open => 'All staff can read it.',
            self::Restricted => 'Staff of the owning department, its Director and their Executive Director.',
            self::Confidential => 'Only the Director and supervising ED (HR for staff personal files). Its title is hidden from others.',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-brand-50 text-brand-800',
            self::Restricted => 'bg-gold-100 text-gold-900',
            self::Confidential => 'bg-red-100 text-red-800',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
