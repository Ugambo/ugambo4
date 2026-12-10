<?php

namespace App\Models;

use App\Enums\ProcurementKind;
use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseRequestStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A purchase request (KTIRS/{DIR}/PRQ/{YEAR}/{SEQ}): what a unit needs, why, by when and from which budget line;
 * recommended by the head of the unit, approved by amount, then sourced by Procurement and ordered.
 */
class PurchaseRequest extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['needed_by'];

    protected $fillable = [
        'number', 'kind', 'title', 'justification', 'directorate_id', 'department_id', 'requested_by', 'budget_line_id', 'needed_by',
        'estimated_total', 'status', 'recommender_id', 'recommended_at', 'approval_level', 'approver_id', 'approved_by', 'approved_at',
        'approved_amount', 'checked_by', 'checked_at', 'awarded_quotation_id', 'award_note', 'awarded_by', 'awarded_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => ProcurementKind::class, 'status' => PurchaseRequestStatus::class, 'needed_by' => 'date', 'estimated_total' => 'decimal:2',
            'approved_amount' => 'decimal:2', 'recommended_at' => 'datetime', 'approved_at' => 'datetime', 'checked_at' => 'datetime',
            'awarded_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseRequestLine::class)->orderBy('line_no');
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class)->orderBy('total');
    }

    public function awardedQuotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'awarded_quotation_id');
    }

    /** The order standing on the request: the latest one not cancelled. */
    public function order(): HasOne
    {
        return $this->hasOne(PurchaseOrder::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('status', '!=', PurchaseOrderStatus::Cancelled->value));
    }

    /** Every order issued on the request, cancelled ones included. */
    public function orders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class)->latest('id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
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

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function awarder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'awarded_by');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(ProcurementEvent::class, 'subject')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, PurchaseRequestStatus::open()));
    }

    /** Who decides at each level, in words. */
    public static function levelLabel(?string $level): string
    {
        return match ($level) {
            'director' => 'the Director of the department',
            'ed' => 'the Executive Director',
            'ec' => 'the Executive Chairman',
            default => '-',
        };
    }
}
