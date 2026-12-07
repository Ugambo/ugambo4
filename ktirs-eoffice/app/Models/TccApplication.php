<?php

namespace App\Models;

use App\Enums\TccStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** An application for a tax clearance certificate, its checks, and the certificate issued (or refusal). */
class TccApplication extends Model
{
    use StoresPlainDates;

    /** What the officer confirms before recommending a certificate. */
    public const CHECKS = [
        'identity' => 'Taxpayer\'s identity and TIN confirmed',
        'three_years' => 'Income and tax for the last three years recorded',
        'returns' => 'Returns filed for the three years',
        'paid' => 'Tax assessed for the three years paid (receipts seen)',
        'no_arrears' => 'No outstanding assessment or arrears',
        'audit' => 'No open tax audit or enforcement case',
    ];

    protected array $plainDates = ['received_on', 'issued_on', 'expires_on'];

    protected $fillable = [
        'number', 'taxpayer_id', 'received_on', 'purpose', 'revenue_centre_id', 'status', 'checks', 'query_note', 'tcc_number', 'issued_on',
        'expires_on', 'verify_code', 'refusal_reason', 'created_by', 'recommended_by', 'recommended_at', 'decided_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'date', 'issued_on' => 'date', 'expires_on' => 'date', 'status' => TccStatus::class, 'checks' => 'array',
            'recommended_at' => 'datetime', 'decided_at' => 'datetime',
        ];
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function years(): HasMany
    {
        return $this->hasMany(TccYear::class)->orderBy('year');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recommender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommended_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, TccStatus::open()));
    }

    /** The date a decision is due. */
    public function dueOn(): Carbon
    {
        return $this->received_on->copy()->addDays((int) Setting::get('tcc_days', 14));
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->dueOn()->lt(today());
    }

    public function allChecked(): bool
    {
        $checks = $this->checks ?? [];

        return collect(array_keys(self::CHECKS))->every(fn ($k) => ! empty($checks[$k]));
    }

    public function isValid(): bool
    {
        return $this->status === TccStatus::Issued && $this->expires_on && $this->expires_on->gte(today());
    }
}
