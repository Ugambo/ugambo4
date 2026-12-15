<?php

namespace App\Models;

use App\Enums\DataRequestStatus;
use App\Models\Concerns\HasUnitTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request for data or statistics: from a unit of the Service (internal), or from outside it (a ministry,
 * researcher or other body), whose release needs approval.
 */
class DataRequest extends Model
{
    use HasUnitTrail;

    protected $fillable = ['source', 'directorate_id', 'requester_name', 'organisation', 'contact', 'subject', 'details', 'purpose', 'needed_by'];

    protected function casts(): array
    {
        return ['status' => DataRequestStatus::class, 'needed_by' => 'date', 'approved_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }

    public function isExternal(): bool
    {
        return $this->source === 'external';
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, [DataRequestStatus::Sent, DataRequestStatus::Declined], true);
    }

    public function isLate(): bool
    {
        return $this->isOpen() && $this->needed_by !== null && $this->needed_by->lt(today());
    }

    /** Who it came from, for lists. */
    public function from(): string
    {
        return $this->isExternal()
            ? trim(($this->requester_name ? $this->requester_name.', ' : '').($this->organisation ?? ''), ', ')
            : ($this->requester?->name ?? '—').($this->directorate ? ' ('.$this->directorate->abbreviation.')' : '');
    }
}
