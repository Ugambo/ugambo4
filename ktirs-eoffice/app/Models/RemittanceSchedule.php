<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The month's schedule of collections (from the accepted returns) against the payments into the State
 * account. Revenue Accounting prepares it, the Director of Revenue Accounting certifies it, it is sent to
 * the Accountant-General, and the acknowledgment is recorded.
 */
class RemittanceSchedule extends Model
{
    public const STATUSES = [
        'draft' => 'Being prepared',
        'certified' => 'Certified',
        'sent' => 'Sent to the Accountant-General',
        'acknowledged' => 'Acknowledged',
    ];

    protected $fillable = ['reference', 'year', 'month', 'status', 'collected', 'remitted', 'remarks', 'prepared_by'];

    protected function casts(): array
    {
        return [
            'collected' => 'decimal:2', 'remitted' => 'decimal:2', 'year' => 'integer', 'month' => 'integer',
            'certified_at' => 'datetime', 'sent_on' => 'date', 'acknowledged_on' => 'date',
        ];
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function certifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'certified_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function badgeClasses(): string
    {
        return match ($this->status) {
            'draft' => 'bg-gray-100 text-gray-700',
            'certified' => 'bg-gold-100 text-gold-900',
            'sent' => 'bg-brand-100 text-brand-800',
            default => 'bg-green-100 text-green-800',
        };
    }

    public function isLocked(): bool
    {
        return $this->status !== 'draft';
    }

    public function periodLabel(): string
    {
        return RevenueReturn::monthLabel($this->year, $this->month);
    }

    /** Not yet paid in: collected less remitted. */
    public function outstanding(): float
    {
        return round((float) $this->collected - (float) $this->remitted, 2);
    }

    /** A month's collections are due in the State account by this date (a day of the month after). */
    public static function dueDate(int $year, int $month): CarbonImmutable
    {
        $day = (int) Setting::get('remittance_due_day', 10);

        return CarbonImmutable::create($year, $month, 1)->addMonthNoOverflow()->day(max(1, min(28, $day)));
    }
}
