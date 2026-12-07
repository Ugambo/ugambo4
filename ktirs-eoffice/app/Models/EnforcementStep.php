<?php

namespace App\Models;

use App\Enums\EnforcementAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step on an enforcement case: a reminder, a demand notice, sealing, a payment seen… */
class EnforcementStep extends Model
{
    protected $table = 'enforcement_actions';

    protected $fillable = ['action', 'done_on', 'amount', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['action' => EnforcementAction::class, 'done_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
