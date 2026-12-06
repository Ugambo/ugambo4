<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRecord extends Model
{
    protected $fillable = ['leave_type_id', 'year', 'start_date', 'end_date', 'resumption_date', 'days', 'document_id', 'relief_user_id', 'status', 'note', 'granted_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'resumption_date' => 'date'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function relief(): BelongsTo
    {
        return $this->belongsTo(User::class, 'relief_user_id');
    }

    public function granter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function scopeGranted(Builder $query): Builder
    {
        return $query->where('status', 'granted');
    }

    public function scopeOnDate(Builder $query, $date): Builder
    {
        return $query->granted()->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date);
    }
}
