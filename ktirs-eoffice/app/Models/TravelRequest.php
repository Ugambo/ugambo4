<?php

namespace App\Models;

use App\Enums\TravelStatus;
use App\Support\WorkingDays;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/** A request to travel on duty (KTIRS/FAD/TRV/{YEAR}/{SEQ}) and the imprest that goes with it. */
class TravelRequest extends Model
{
    use Concerns\StoresPlainDates;

    public const MODES = ['official_vehicle' => 'Official vehicle', 'road' => 'Public transport (road)', 'air' => 'By air', 'other' => 'Other'];

    protected array $plainDates = ['departs_on', 'returns_on', 'advance_paid_on', 'returned_on', 'settled_on'];

    protected $fillable = ['number', 'traveller_id', 'directorate_id', 'department_id', 'created_by', 'purpose', 'travel_reason_id', 'destination', 'distance_km', 'scope', 'departs_on',
        'returns_on', 'mode', 'document_id', 'diary_entry_id', 'grade_level', 'rate', 'nights', 'day_share', 'allowance', 'fare', 'other_costs', 'other_note', 'estimate',
        'advance_requested', 'status', 'recommender_id', 'approver_id'];

    protected function casts(): array
    {
        return [
            'status' => TravelStatus::class, 'departs_on' => 'date', 'returns_on' => 'date', 'advance_paid_on' => 'date', 'returned_on' => 'date',
            'settled_on' => 'date', 'recommended_at' => 'datetime', 'approved_at' => 'datetime', 'submitted_at' => 'datetime', 'retired_at' => 'datetime',
            'rate' => 'decimal:2', 'allowance' => 'decimal:2', 'fare' => 'decimal:2', 'other_costs' => 'decimal:2', 'estimate' => 'decimal:2',
            'advance_requested' => 'decimal:2', 'advance_paid' => 'decimal:2', 'actual_allowance' => 'decimal:2', 'actual_fare' => 'decimal:2',
            'actual_other' => 'decimal:2', 'actual_total' => 'decimal:2', 'balance' => 'decimal:2', 'grade_level' => 'integer', 'nights' => 'integer',
            'actual_nights' => 'integer', 'distance_km' => 'integer', 'day_share' => 'decimal:2',
        ];
    }

    public function traveller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traveller_id');
    }

    public function reason(): BelongsTo
    {
        return $this->belongsTo(TravelReason::class, 'travel_reason_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function diaryEntry(): BelongsTo
    {
        return $this->belongsTo(DiaryEntry::class);
    }

    public function recommender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommender_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function advancer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'advance_by');
    }

    public function retirer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retired_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TravelEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('status', [TravelStatus::Approved->value, TravelStatus::Advanced->value, TravelStatus::Retiring->value]);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', [TravelStatus::Recommendation->value, TravelStatus::Approval->value]);
    }

    /** Back from the trip and the report and retirement not yet sent. */
    public function scopeToRetire(Builder $query): Builder
    {
        return $query->whereIn('status', [TravelStatus::Approved->value, TravelStatus::Advanced->value])->where('returns_on', '<', today()->toDateString());
    }

    /** Overlapping another trip of the same traveller. */
    public function scopeOverlapping(Builder $query, $from, $to): Builder
    {
        return $query->where('departs_on', '<=', Carbon::parse($to)->toDateString())->where('returns_on', '>=', Carbon::parse($from)->toDateString());
    }

    /** The day by which the report and retirement are due. */
    public function retireBy(): Carbon
    {
        return WorkingDays::add($this->returns_on->copy(), (int) Setting::get('travel_retire_days', 10));
    }

    public function retirementOverdue(): bool
    {
        return in_array($this->status, [TravelStatus::Approved, TravelStatus::Advanced], true) && $this->retireBy()->lt(today());
    }

    public function hasAdvance(): bool
    {
        return (float) $this->advance_requested > 0;
    }

    public function waitingForAdvance(): bool
    {
        return $this->status === TravelStatus::Approved && $this->hasAdvance();
    }

    public function scopeLabel(): string
    {
        return TravelRate::SCOPES[$this->scope] ?? $this->scope;
    }

    public function modeLabel(): string
    {
        return self::MODES[$this->mode] ?? $this->mode;
    }

    public function period(): string
    {
        return $this->departs_on->isSameDay($this->returns_on) ? $this->departs_on->format('D j M Y')
            : $this->departs_on->format('j M').' – '.$this->returns_on->format('j M Y');
    }

    public static function nightsLabel(?int $nights): string
    {
        return $nights ? $nights.' night'.($nights === 1 ? '' : 's') : 'day trip';
    }

    /** How the allowance was worked out: nights at the rate, or for a day trip a share of the rate. */
    public function allowanceBasis(?int $nights = null): string
    {
        $nights ??= $this->nights;
        if ($nights > 0) {
            return $nights.' night'.($nights === 1 ? '' : 's').' × '.self::naira($this->rate);
        }
        if (! (float) $this->day_share) {
            return 'Day trip'.($this->distance_km ? ', '.number_format($this->distance_km).' km' : '').': no allowance';
        }

        return 'Day trip, '.number_format((int) $this->distance_km).' km: '.rtrim(rtrim(number_format((float) $this->day_share, 2), '0'), '.').'% of '.self::naira($this->rate);
    }

    public function stateLabel(): string
    {
        if ($this->retirementOverdue()) {
            return 'Retirement overdue since '.$this->retireBy()->format('j M');
        }
        if ($this->status === TravelStatus::Approved && $this->hasAdvance()) {
            return 'Approved: advance to pay';
        }
        if ($this->status === TravelStatus::Retired && $this->balance !== null && (float) $this->balance != 0.0) {
            return 'Retired: '.((float) $this->balance > 0 ? 'refunded' : 'reimbursed');
        }

        return $this->status->label();
    }

    public function stateClasses(): string
    {
        return $this->retirementOverdue() ? 'bg-red-100 text-red-800' : $this->status->badgeClasses();
    }

    public static function naira($amount): string
    {
        return '₦'.number_format((float) $amount, 2);
    }
}
