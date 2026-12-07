<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message on a request for advice, or a note among Legal staff only. */
class LegalAdviceComment extends Model
{
    protected $fillable = ['user_id', 'kind', 'body', 'internal'];

    protected function casts(): array
    {
        return ['internal' => 'boolean'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(LegalAdviceRequest::class, 'legal_advice_request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return $this->internal ? 'Legal only' : match ($this->kind) {
            'assigned' => 'Assigned',
            'status' => 'Status',
            default => 'Message',
        };
    }
}
