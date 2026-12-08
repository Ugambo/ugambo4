<?php

namespace App\Enums;

/** Where a taxpayer's registration stands. The registration itself is done on TMS; the TIN it gives is recorded here. */
enum RegistrationStatus: string
{
    case Received = 'received';
    case Query = 'query';
    case Submitted = 'submitted';
    case Issued = 'issued';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::Query => 'Papers missing (queried)',
            self::Submitted => 'Being registered on TMS',
            self::Issued => 'Registered on TMS',
            self::Rejected => 'Rejected',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Received => 'bg-blue-100 text-blue-800',
            self::Query => 'bg-gold-100 text-gold-900',
            self::Submitted => 'bg-blue-100 text-blue-800',
            self::Issued => 'bg-brand-100 text-brand-800',
            self::Rejected => 'bg-red-100 text-red-800',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** @return self[] */
    public static function open(): array
    {
        return [self::Received, self::Query, self::Submitted];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
