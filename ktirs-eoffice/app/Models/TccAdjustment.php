<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A change to one year's figures in a TCC assessment, with the reason (e.g. income found in a bank statement). */
class TccAdjustment extends Model
{
    public const FIELDS = ['income' => 'Income', 'tax_assessed' => 'Tax due', 'tax_paid' => 'Tax paid'];

    protected $fillable = ['tcc_application_id', 'year', 'field', 'amount', 'reason', 'user_id'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'amount' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fieldLabel(): string
    {
        return self::FIELDS[$this->field] ?? $this->field;
    }
}
