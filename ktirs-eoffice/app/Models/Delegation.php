<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Lets a delegate (usually a Secretary/PA) act on behalf of a principal
 * (EC, ED or Director) between two dates. Actions are recorded as
 * "by <delegate> on behalf of <principal>".
 */
class Delegation extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = ['principal_id', 'delegate_id', 'starts_on', 'ends_on', 'reason', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];
    }

    public function principal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'principal_id');
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Delegations in force today. */
    public function scopeCurrent($query)
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->whereDate('starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }

    public function isCurrent(): bool
    {
        $today = now()->startOfDay();

        return $this->is_active
            && $this->starts_on->lte($today)
            && ($this->ends_on === null || $this->ends_on->gte($today));
    }

    public function statusLabel(): string
    {
        if (! $this->is_active) {
            return 'Revoked';
        }
        if ($this->starts_on->isFuture()) {
            return 'Scheduled';
        }
        if ($this->ends_on && $this->ends_on->lt(now()->startOfDay())) {
            return 'Expired';
        }

        return 'Active';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->useLogName('admin');
    }
}
