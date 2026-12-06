<?php

namespace App\Enums;

/**
 * Kinds of directorate activity that move through the same minute/forward/approve workflow.
 * Leave applications and HR requests go to HR through the same workflow; incoming
 * letters are logged by Registry and outgoing letters end with Registry's dispatch.
 */
enum DocumentType: string
{
    case Memo = 'memo';
    case Letter = 'letter';
    case Report = 'report';
    case Voucher = 'voucher';
    case StoreRequisition = 'store_requisition';
    case LeaveApplication = 'leave';
    case HrRequest = 'hr_request';
    case Incoming = 'incoming';
    case Outgoing = 'outgoing';

    public function label(): string
    {
        return match ($this) {
            self::Memo => 'Memo',
            self::Letter => 'Internal letter',
            self::Report => 'Report',
            self::Voucher => 'Payment voucher',
            self::StoreRequisition => 'Store requisition',
            self::LeaveApplication => 'Leave application',
            self::HrRequest => 'HR request',
            self::Incoming => 'Incoming letter',
            self::Outgoing => 'Outgoing letter',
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
            self::LeaveApplication => 'LV',
            self::HrRequest => 'HRQ',
            self::Incoming => 'IN',
            self::Outgoing => 'OUT',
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

    /** Personal staff matters handled by HR (the body/reason may be short). */
    public function isHrMatter(): bool
    {
        return in_array($this, [self::LeaveApplication, self::HrRequest], true);
    }

    /** Letters exchanged with outside bodies (logged or dispatched by Registry). */
    public function isExternal(): bool
    {
        return in_array($this, [self::Incoming, self::Outgoing], true);
    }

    /**
     * Chosen when written: the file the document goes into, so it can be
     * found again. HR matters go to the applicant's personal file and logged
     * letters are filed by the office before they are closed.
     */
    public function needsFileWhenSent(): bool
    {
        return ! $this->isHrMatter() && $this !== self::Incoming;
    }

    /** Incoming letters are logged by Registry, never composed. */
    public function isComposable(): bool
    {
        return $this !== self::Incoming;
    }

    /** @return self[] */
    public static function composable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $t) => $t->isComposable()));
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Memo => 'bg-brand-100 text-brand-800',
            self::Letter => 'bg-sky-100 text-sky-800',
            self::Report => 'bg-violet-100 text-violet-800',
            self::Voucher => 'bg-gold-100 text-gold-800',
            self::StoreRequisition => 'bg-orange-100 text-orange-800',
            self::LeaveApplication => 'bg-teal-100 text-teal-800',
            self::HrRequest => 'bg-pink-100 text-pink-800',
            self::Incoming => 'bg-indigo-100 text-indigo-800',
            self::Outgoing => 'bg-cyan-100 text-cyan-800',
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
