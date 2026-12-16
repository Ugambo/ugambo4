<?php

namespace App\Enums;

/** What kind of risk a risk-register entry is. */
enum RiskCategory: string
{
    case Strategic = 'strategic';
    case Operational = 'operational';
    case Financial = 'financial';
    case Compliance = 'compliance';
    case Fraud = 'fraud';
    case Ict = 'ict';
    case Reputational = 'reputational';

    public function label(): string
    {
        return match ($this) {
            self::Strategic => 'Strategic',
            self::Operational => 'Operational',
            self::Financial => 'Financial',
            self::Compliance => 'Compliance and legal',
            self::Fraud => 'Fraud and integrity',
            self::Ict => 'ICT and information',
            self::Reputational => 'Reputational',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
