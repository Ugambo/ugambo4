<?php

namespace App\Models;

use App\Enums\CaseStatus;
use App\Enums\ServiceCategory;
use App\Enums\ServiceChannel;
use App\Models\Concerns\StoresPlainDates;
use App\Support\WorkingDays;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A taxpayer's enquiry, complaint or request at the service desk. An office of null is the desk at headquarters. */
class ServiceCase extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['due_on'];

    protected $fillable = [
        'number', 'received_at', 'channel', 'category', 'urgent', 'taxpayer_id', 'tin', 'contact_name', 'contact_phone', 'contact_email',
        'revenue_centre_id', 'subject', 'details', 'status', 'assigned_to', 'due_on', 'resolution', 'resolved_at', 'resolved_by',
        'closed_at', 'closed_by', 'satisfaction', 'feedback', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime', 'resolved_at' => 'datetime', 'closed_at' => 'datetime', 'due_on' => 'date', 'urgent' => 'boolean',
            'channel' => ServiceChannel::class, 'category' => ServiceCategory::class, 'status' => CaseStatus::class, 'satisfaction' => 'integer',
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

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ServiceCaseNote::class)->orderBy('id');
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, CaseStatus::open()));
    }

    public function scopeOverdue($query)
    {
        return $query->open()->where('due_on', '<', today()->toDateString());
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_on->lt(today());
    }

    /** Resolved within the time allowed (null while open). */
    public function resolvedOnTime(): ?bool
    {
        return $this->resolved_at ? $this->resolved_at->startOfDay()->lte($this->due_on) : null;
    }

    /** Working days from receipt to resolution (null while open). */
    public function daysToResolve(): ?float
    {
        return $this->resolved_at ? WorkingDays::elapsed($this->received_at, $this->resolved_at) : null;
    }

    public function officeName(): string
    {
        return $this->office?->name ?? 'Taxpayer Service (HQ)';
    }
}
