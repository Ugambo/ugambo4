<?php

namespace App\Enums;

/** Where an audit query stands. */
enum AuditQueryStatus: string
{
    case Issued = 'issued';
    case Replied = 'replied';
    case Escalated = 'escalated';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Issued => 'Waiting for the unit\'s reply',
            self::Replied => 'Replied; with Internal Audit',
            self::Escalated => 'Referred to the EC',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Issued => 'bg-gold-100 text-gold-900',
            self::Replied => 'bg-blue-100 text-blue-800',
            self::Escalated => 'bg-red-100 text-red-800',
            self::Closed => 'bg-brand-100 text-brand-800',
        };
    }

    public function isOpen(): bool
    {
        return $this !== self::Closed;
    }

    /** @return self[] */
    public static function open(): array
    {
        return [self::Issued, self::Replied, self::Escalated];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
