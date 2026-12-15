<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A key handed out from the keys register, and its return. */
class KeyIssue extends Model
{
    protected $fillable = ['security_key_id', 'issued_to', 'issued_by', 'issued_at', 'due_back_at', 'note'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'due_back_at' => 'datetime', 'returned_at' => 'datetime', 'lost' => 'boolean'];
    }

    public function key(): BelongsTo
    {
        return $this->belongsTo(SecurityKey::class, 'security_key_id');
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_to');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function scopeOut(Builder $query): Builder
    {
        return $query->whereNull('returned_at')->where('lost', false);
    }

    public function isLate(): bool
    {
        return $this->returned_at === null && ! $this->lost && $this->due_back_at !== null && $this->due_back_at->isPast();
    }
}
