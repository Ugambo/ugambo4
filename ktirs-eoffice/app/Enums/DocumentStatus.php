<?php

namespace App\Enums;

enum DocumentStatus: string
{
    case Draft = 'draft';
    case InProgress = 'in_progress';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InProgress => 'In progress',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Closed => 'Closed / filed',
        };
    }

    /** Someone currently holds the document and must act on it. */
    public function isOpen(): bool
    {
        return in_array($this, [self::InProgress, self::Approved], true);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::InProgress => 'bg-sky-100 text-sky-800',
            self::Approved => 'bg-brand-100 text-brand-800',
            self::Rejected => 'bg-red-100 text-red-800',
            self::Closed => 'bg-slate-200 text-slate-700',
        };
    }

    /** @return string[] */
    public static function openValues(): array
    {
        return [self::InProgress->value, self::Approved->value];
    }

    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}
