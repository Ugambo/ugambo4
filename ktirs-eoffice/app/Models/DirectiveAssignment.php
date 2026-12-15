<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One officer's part in a directive: acknowledged, worked on, reported done, accepted by the issuer. */
class DirectiveAssignment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => AssignmentStatus::class, 'acknowledged_at' => 'datetime', 'submitted_at' => 'datetime',
            'completed_at' => 'datetime', 'reminded_at' => 'datetime',
        ];
    }

    public function directive(): BelongsTo
    {
        return $this->belongsTo(Directive::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accepter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function isOverdue(): bool
    {
        return $this->status->isWorking() && $this->directive->due_on->lt(today());
    }
}
