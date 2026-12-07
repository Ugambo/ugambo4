<?php

namespace App\Models;

use App\Enums\AdviceKind;
use App\Enums\AdviceStatus;
use App\Models\Concerns\StoresPlainDates;
use App\Support\WorkingDays;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A department's request for legal advice: KTIRS/LSD/ADV/{YEAR}/{SEQ}. */
class LegalAdviceRequest extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['due_on'];

    protected $fillable = [
        'number', 'kind', 'subject', 'details', 'requester_id', 'directorate_id', 'department_id', 'urgent', 'due_on', 'status', 'assigned_to',
        'advice', 'answered_at', 'answered_by', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'kind' => AdviceKind::class, 'status' => AdviceStatus::class, 'urgent' => 'boolean', 'due_on' => 'date', 'answered_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(LegalAdviceComment::class)->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, AdviceStatus::open()));
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->where('due_on', '<', today()->toDateString());
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_on->lt(today());
    }

    public function answeredOnTime(): ?bool
    {
        return $this->answered_at ? $this->answered_at->startOfDay()->lte($this->due_on) : null;
    }

    /** Working days from the request to the advice (null while open). */
    public function daysToAnswer(): ?float
    {
        return $this->answered_at ? WorkingDays::elapsed($this->created_at, $this->answered_at) : null;
    }

    public function unitName(): string
    {
        return $this->department?->name ?? $this->directorate?->name ?? '—';
    }
}
