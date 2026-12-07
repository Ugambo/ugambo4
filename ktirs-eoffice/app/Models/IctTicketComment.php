<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An entry in a help desk request's trail: a comment, an assignment or a change of status. Internal ones are for ICT staff only. */
class IctTicketComment extends Model
{
    protected $fillable = ['ict_ticket_id', 'user_id', 'kind', 'internal', 'body'];

    protected function casts(): array
    {
        return ['internal' => 'boolean'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(IctTicket::class, 'ict_ticket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return match (true) {
            $this->internal => 'ICT only',
            $this->kind === 'assigned' => 'Assigned',
            $this->kind === 'status' => 'Status',
            default => 'Comment',
        };
    }
}
