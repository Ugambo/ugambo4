<?php

namespace App\Models;

use App\Enums\DisposalStatus;
use App\Enums\RecordDisposalMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A disposal: closed files Registry proposes to destroy once their retention
 * period has run, the approval, and the certificate of destruction. The
 * files' register entries and electronic folios are kept.
 */
class Disposal extends Model
{
    use LogsActivity;

    protected $fillable = ['reason', 'method'];

    protected $attributes = ['status' => 'proposed'];

    protected function casts(): array
    {
        return [
            'status' => DisposalStatus::class, 'method' => RecordDisposalMethod::class,
            'proposed_at' => 'datetime', 'decided_at' => 'datetime', 'destroyed_on' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('records')
            ->logOnly(['reference', 'status', 'method', 'decided_by', 'destroyed_on', 'witness_name'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function files(): HasMany
    {
        return $this->hasMany(OfficeFile::class)->orderBy('file_number');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function destroyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'destroyed_by');
    }
}
