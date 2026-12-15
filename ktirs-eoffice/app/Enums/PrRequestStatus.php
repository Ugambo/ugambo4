<?php

namespace App\Enums;

/** A request to Public Relations. */
enum PrRequestStatus: string
{
    case New = 'new';
    case Accepted = 'accepted';
    case Done = 'done';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New: PR to take up',
            self::Accepted => 'Being handled',
            self::Done => 'Done',
            self::Declined => 'Declined',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::New => 'bg-gold-100 text-gold-900',
            self::Accepted => 'bg-sky-100 text-sky-800',
            self::Done => 'bg-brand-100 text-brand-800',
            self::Declined => 'bg-gray-200 text-gray-600',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
