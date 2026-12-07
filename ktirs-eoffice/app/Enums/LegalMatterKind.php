<?php

namespace App\Enums;

/** What a legal matter is about. */
enum LegalMatterKind: string
{
    case TaxRecovery = 'tax_recovery';
    case TatAppeal = 'tat_appeal';
    case Prosecution = 'prosecution';
    case SuitAgainst = 'suit_against';
    case Employment = 'employment';
    case Contract = 'contract';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::TaxRecovery => 'Recovery of tax (KTIRS suing)',
            self::TatAppeal => 'Appeal at the Tax Appeal Tribunal',
            self::Prosecution => 'Prosecution of a tax offence',
            self::SuitAgainst => 'Suit against KTIRS',
            self::Employment => 'Staff or employment dispute',
            self::Contract => 'Contract or property dispute',
            self::Other => 'Other',
        };
    }

    /** KTIRS's usual side: it sues, prosecutes or recovers; it answers appeals and suits against it. */
    public function defaultSide(): string
    {
        return in_array($this, [self::TatAppeal, self::SuitAgainst, self::Employment], true) ? 'defendant' : 'claimant';
    }

    /** Short name for tables. */
    public function short(): string
    {
        return match ($this) {
            self::TaxRecovery => 'Tax recovery',
            self::TatAppeal => 'TAT appeal',
            self::Prosecution => 'Prosecution',
            self::SuitAgainst => 'Suit against KTIRS',
            self::Employment => 'Employment',
            self::Contract => 'Contract or property',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
