<?php

namespace App\Enums;

/** Where a help desk request stands. Open, in progress and on hold count as open. */
enum TicketStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case OnHold = 'on_hold';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Waiting for a technician',
            self::InProgress => 'Being worked on',
            self::OnHold => 'On hold',
            self::Resolved => 'Resolved, to confirm',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-blue-100 text-blue-800',
            self::InProgress => 'bg-blue-100 text-blue-800',
            self::OnHold => 'bg-gold-100 text-gold-900',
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
        return [self::Open, self::InProgress, self::OnHold];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
