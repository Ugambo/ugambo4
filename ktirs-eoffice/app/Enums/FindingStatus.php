<?php

namespace App\Enums;

/** Where an audit finding stands. */
enum FindingStatus: string
{
    case Open = 'open';
    case Responded = 'responded';
    case Implemented = 'implemented';
    case Closed = 'closed';
    case RiskAccepted = 'risk_accepted';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Waiting for the unit\'s response',
            self::Responded => 'Action agreed; being carried out',
            self::Implemented => 'Reported done; for Audit to verify',
            self::Closed => 'Closed: verified by Audit',
            self::RiskAccepted => 'Closed: risk accepted by management',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-gold-100 text-gold-900',
            self::Responded => 'bg-blue-100 text-blue-800',
            self::Implemented => 'bg-purple-100 text-purple-800',
            self::Closed => 'bg-brand-100 text-brand-800',
            self::RiskAccepted => 'bg-gray-100 text-gray-700',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** @return self[] */
    public static function open(): array
    {
        return [self::Open, self::Responded, self::Implemented];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
