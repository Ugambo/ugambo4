<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One clock-in on a fingerprint device: the device's user ID (PIN) and the time. */
class AttendancePunch extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['punched_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id');
    }

    public function verifyLabel(): string
    {
        return match ((int) $this->verify) {
            1 => 'Fingerprint', 15 => 'Face', 3, 4 => 'Password', 2, 11 => 'Card', 0 => 'Password', default => '—',
        };
    }
}
