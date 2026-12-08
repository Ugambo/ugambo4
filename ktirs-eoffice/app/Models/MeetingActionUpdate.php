<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Progress on an action point: an update, done, reopened or given to someone else. */
class MeetingActionUpdate extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['meeting_action_id', 'user_id', 'kind', 'body'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(MeetingAction::class, 'meeting_action_id');
    }
}
