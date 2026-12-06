<?php

namespace App\Enums;

/**
 * Kinds of directorate activity that move through the same minute/forward/approve workflow.
 * Incoming/outgoing correspondence (Phase 4) and HR requests (Phase 6) are added later.
 */
enum DocumentType: string
{
    case Memo = 'memo';
    case Letter = 'letter';
    case Report = 'report';
    case Voucher = 'voucher';
    case StoreRequisition = 'store_requisition';

    public function label(): string
    {
        return match ($this) {
            self::Memo => 'Memo',
            self::Letter => 'Internal letter',
            self::Report => 'Report',
            self::Voucher => 'Payment voucher',
            self::StoreRequisition => 'Store requisition',
        };
    }

    /** Code used in reference numbers ({TYPE}). */
    public function code(): string
    {
        return match ($this) {
            self::Memo => 'MEMO',
            self::Letter => 'LTR',
            self::Report => 'RPT',
            self::Voucher => 'PV',
            self::StoreRequisition => 'SRQ',
        };
    }

    /** Has a table of line items. */
    public function hasItems(): bool
    {
        return in_array($this, [self::Voucher, self::StoreRequisition], true);
    }

    /** Line items carry money amounts. */
    public function hasAmounts(): bool
    {
        return $this === self::Voucher;
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Memo => 'bg-brand-100 text-brand-800',
            self::Letter => 'bg-sky-100 text-sky-800',
            self::Report => 'bg-violet-100 text-violet-800',
            self::Voucher => 'bg-gold-100 text-gold-800',
            self::StoreRequisition => 'bg-orange-100 text-orange-800',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}
