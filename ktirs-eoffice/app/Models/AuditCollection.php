<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A payment of the additional assessment, as seen on the bank statement or receipt. */
class AuditCollection extends Model
{
    protected $fillable = ['received_on', 'amount', 'reference', 'note', 'recorded_by'];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
