<?php

namespace App\Enums;

/** Every change to stock is made by a voucher of one of these kinds. */
enum StockVoucherKind: string
{
    case Opening = 'opening';
    case Receipt = 'receipt';
    case Issue = 'issue';
    case Return = 'return';
    case Adjustment = 'adjustment';
    case Transfer = 'transfer';
    case Count = 'count';

    public function label(): string
    {
        return match ($this) {
            self::Opening => 'Opening balance',
            self::Receipt => 'Store receipt voucher',
            self::Issue => 'Store issue voucher',
            self::Return => 'Return to store',
            self::Adjustment => 'Stock adjustment',
            self::Transfer => 'Transfer between stores',
            self::Count => 'Stock count',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Opening => 'Opening',
            self::Receipt => 'Receipt',
            self::Issue => 'Issue',
            self::Return => 'Return',
            self::Adjustment => 'Adjustment',
            self::Transfer => 'Transfer',
            self::Count => 'Count',
        };
    }

    /** Reference code: KTIRS/STR/{code}/{year}/{no}. */
    public function code(): string
    {
        return match ($this) {
            self::Opening => 'OPN',
            self::Receipt => 'SRV',
            self::Issue => 'SIV',
            self::Return => 'SRN',
            self::Adjustment => 'ADJ',
            self::Transfer => 'STV',
            self::Count => 'STC',
        };
    }

    /** Adjustments and count differences change stock only once approved. */
    public function needsApproval(): bool
    {
        return in_array($this, [self::Adjustment, self::Count], true);
    }

    /** Kinds a storekeeper records from the general voucher form. @return self[] */
    public static function recordable(): array
    {
        return [self::Receipt, self::Return, self::Adjustment, self::Transfer, self::Opening];
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Opening => 'bg-gray-100 text-gray-700',
            self::Receipt => 'bg-brand-100 text-brand-800',
            self::Issue => 'bg-orange-100 text-orange-800',
            self::Return => 'bg-sky-100 text-sky-800',
            self::Adjustment => 'bg-purple-100 text-purple-800',
            self::Transfer => 'bg-indigo-100 text-indigo-800',
            self::Count => 'bg-gold-100 text-gold-900',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
