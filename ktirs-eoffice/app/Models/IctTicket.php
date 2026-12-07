<?php

namespace App\Models;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Concerns\StoresPlainDates;
use App\Support\WorkingDays;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A request to the ICT help desk from a member of staff. */
class IctTicket extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['due_on'];

    protected $fillable = [
        'number', 'requester_id', 'directorate_id', 'department_id', 'category', 'priority', 'subject', 'details', 'ict_asset_id', 'status', 'assigned_to',
        'due_on', 'resolution', 'resolved_at', 'resolved_by', 'closed_at', 'auto_closed', 'rating', 'feedback', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'due_on' => 'date', 'resolved_at' => 'datetime', 'closed_at' => 'datetime', 'auto_closed' => 'boolean', 'rating' => 'integer',
            'category' => TicketCategory::class, 'priority' => TicketPriority::class, 'status' => TicketStatus::class,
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

    public function asset(): BelongsTo
    {
        return $this->belongsTo(IctAsset::class, 'ict_asset_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(IctTicketComment::class)->orderBy('id');
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, TicketStatus::open()));
    }

    public function scopeOverdue($query)
    {
        return $query->open()->where('due_on', '<', today()->toDateString());
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_on->lt(today());
    }

    /** Fixed within the time allowed (null while open). */
    public function resolvedOnTime(): ?bool
    {
        return $this->resolved_at ? $this->resolved_at->startOfDay()->lte($this->due_on) : null;
    }

    /** Working days from the request to the fix (null while open). */
    public function daysToResolve(): ?float
    {
        return $this->resolved_at ? WorkingDays::elapsed($this->created_at, $this->resolved_at) : null;
    }

    public function unitName(): string
    {
        return $this->department?->name ?? $this->directorate?->name ?? '—';
    }
}
