<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A line of the audit findings: tax due, tax paid, the difference, penalty and interest. */
class AuditFinding extends Model
{
    protected $fillable = ['tax_head_id', 'description', 'tax_due', 'tax_paid', 'penalty', 'interest', 'note'];

    protected function casts(): array
    {
        return ['tax_due' => 'decimal:2', 'tax_paid' => 'decimal:2', 'penalty' => 'decimal:2', 'interest' => 'decimal:2'];
    }

    public function taxHead(): BelongsTo
    {
        return $this->belongsTo(TaxHead::class);
    }

    /** Tax due less tax paid (never below nil: overpayment is a refund matter, not an assessment). */
    public function difference(): float
    {
        return round(max(0, (float) $this->tax_due - (float) $this->tax_paid), 2);
    }

    public function additional(): float
    {
        return round($this->difference() + (float) $this->penalty + (float) $this->interest, 2);
    }
}
