<?php

namespace App\Models;

use App\Enums\Rank;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Posting extends Model
{
    protected $fillable = [
        'to_directorate_id', 'to_department_id', 'new_designation', 'new_rank', 'head_of',
        'effective_date', 'reference', 'reason', 'handover_to_id',
    ];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'applied_at' => 'datetime', 'new_rank' => Rank::class];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id');
    }

    public function fromDirectorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class, 'from_directorate_id');
    }

    public function fromDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'from_department_id');
    }

    public function toDirectorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class, 'to_directorate_id');
    }

    public function toDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    public function handoverTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handover_to_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public static function unitLabel(?Directorate $dir, ?Department $dept): string
    {
        if (! $dir) {
            return 'No directorate (e.g. Office of the EC)';
        }

        return $dir->abbreviation.($dept ? ' · '.$dept->name : '');
    }
}
