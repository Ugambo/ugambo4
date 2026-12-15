<?php

namespace App\Models;

use App\Enums\GatePassReason;
use App\Enums\GatePassStatus;
use App\Models\Concerns\HasUnitTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A pass for property to leave the premises: approved by the head of the department, checked out (and back) at the gate. */
class GatePass extends Model
{
    use HasUnitTrail;

    protected $fillable = ['carrier_name', 'items', 'reason', 'destination', 'returnable', 'expected_return_on'];

    protected function casts(): array
    {
        return ['reason' => GatePassReason::class, 'status' => GatePassStatus::class, 'returnable' => 'boolean', 'expected_return_on' => 'date', 'decided_at' => 'datetime', 'out_at' => 'datetime', 'returned_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class, 'directorate_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function outBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'out_by');
    }

    public function returnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function isOverdue(): bool
    {
        return $this->status === GatePassStatus::Out && $this->expected_return_on !== null && $this->expected_return_on->lt(today());
    }
}
