<?php

namespace App\Models;

use App\Enums\HistoryKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffHistory extends Model
{
    protected $table = 'staff_history';

    protected $fillable = ['kind', 'event_date', 'title', 'details', 'reference', 'data', 'recorded_by'];

    protected function casts(): array
    {
        return ['kind' => HistoryKind::class, 'event_date' => 'date', 'data' => 'array'];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
