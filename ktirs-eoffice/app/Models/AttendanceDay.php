<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One officer's working day: when they clocked in and out, or why they were not in. */
class AttendanceDay extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['work_date'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'clock_in_at' => 'datetime', 'clock_out_at' => 'datetime', 'status' => AttendanceStatus::class];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id')->withTrashed();
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(AttendanceException::class);
    }

    public function workedLabel(): string
    {
        return $this->worked_minutes ? intdiv($this->worked_minutes, 60).'h '.str_pad((string) ($this->worked_minutes % 60), 2, '0', STR_PAD_LEFT).'m' : '—';
    }
}
