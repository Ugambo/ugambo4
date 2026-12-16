<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Symfony\Component\HttpFoundation\IpUtils;

/** A fingerprint clock (ZKTeco) at a gate: headquarters when it has no area office, else that area office. */
class AttendanceDevice extends Model
{
    protected $fillable = ['name', 'serial_number', 'department_id', 'location', 'allowed_ips'];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime', 'last_punch_at' => 'datetime', 'approved_at' => 'datetime', 'reminded_at' => 'datetime',
            'punches_count' => 'integer',
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function placeLabel(): string
    {
        return trim(($this->office?->name ?? 'Headquarters').($this->location ? ' — '.$this->location : ''));
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'active' => 'In use', 'disabled' => 'Switched off', default => 'Waiting for approval',
        };
    }

    /** Whether a request from this address may speak for the device (blank list: from anywhere). */
    public function allowsIp(?string $ip): bool
    {
        $list = preg_split('/[\s,]+/', (string) $this->allowed_ips, -1, PREG_SPLIT_NO_EMPTY);

        return $list === [] || ($ip !== null && IpUtils::checkIp($ip, $list));
    }

    /** Not heard from for over two hours of a working day while switched on. */
    public function isSilent(): bool
    {
        return $this->isActive() && (! $this->last_seen_at || $this->last_seen_at->lt(now()->subHours(2)));
    }
}
