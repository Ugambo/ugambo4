<?php

namespace App\Enums;

/** Where a service desk case stands. Open, in progress and awaiting the taxpayer count as open. */
enum CaseStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case AwaitingTaxpayer = 'awaiting_taxpayer';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::InProgress => 'In progress',
            self::AwaitingTaxpayer => 'Waiting for the taxpayer',
            self::Resolved => 'Resolved',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-blue-100 text-blue-800',
            self::InProgress => 'bg-blue-100 text-blue-800',
            self::AwaitingTaxpayer => 'bg-gold-100 text-gold-900',
            self::Resolved => 'bg-brand-100 text-brand-800',
            self::Closed => 'bg-gray-100 text-gray-700',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** @return self[] */
    public static function open(): array
    {
        return [self::Open, self::InProgress, self::AwaitingTaxpayer];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
