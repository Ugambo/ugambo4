<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A member, or someone invited, on a meeting's list, with whether they attended. */
class MeetingAttendee extends Model
{
    public const ATTENDANCE = ['present' => 'Present', 'apology' => 'Absent with apology', 'absent' => 'Absent'];

    protected $fillable = ['meeting_id', 'user_id', 'role', 'attendance'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function attendanceLabel(): string
    {
        return self::ATTENDANCE[$this->attendance] ?? 'Not recorded';
    }
}
