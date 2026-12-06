<?php

namespace App\Models;

use App\Enums\ReturnStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An office's monthly collection return: what it collected and banked, per tax head. */
class RevenueReturn extends Model
{
    protected $fillable = ['reference', 'revenue_centre_id', 'year', 'month', 'status', 'total_collected', 'total_banked', 'remarks', 'prepared_by'];

    protected function casts(): array
    {
        return [
            'status' => ReturnStatus::class,
            'year' => 'integer', 'month' => 'integer',
            'total_collected' => 'decimal:2', 'total_banked' => 'decimal:2',
            'submitted_at' => 'datetime', 'verified_at' => 'datetime', 'accepted_at' => 'datetime', 'queried_at' => 'datetime',
        ];
    }

    public function centre(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RevenueReturnLine::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(RevenueReturnStep::class)->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function acceptor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    /** "November 2026" */
    public function periodLabel(): string
    {
        return self::monthLabel($this->year, $this->month);
    }

    public static function monthLabel(int $year, int $month): string
    {
        return CarbonImmutable::create($year, $month, 1)->format('F Y');
    }

    /** When the return for a month is due: the set day of the following month. */
    public static function dueDate(int $year, int $month): CarbonImmutable
    {
        return CarbonImmutable::create($year, $month, 1)->addMonth()->day((int) Setting::get('revenue_return_due_day', 10))->endOfDay();
    }

    public function dueOn(): CarbonImmutable
    {
        return self::dueDate($this->year, $this->month);
    }

    /** Days late when sent (or until now, if not sent yet); 0 if on time. */
    public function daysLate(): int
    {
        $sent = CarbonImmutable::parse($this->submitted_at ?? now());
        $due = $this->dueOn();

        return $sent->lte($due) ? 0 : (int) $due->startOfDay()->diffInDays($sent->startOfDay());
    }

    public static function referenceFor(RevenueCentre $centre, int $year, int $month): string
    {
        return sprintf('KTIRS/REV/%s/%04d-%02d', $centre->code, $year, $month);
    }

    public function scopeAccepted($query)
    {
        return $query->where('status', ReturnStatus::Accepted->value);
    }
}
