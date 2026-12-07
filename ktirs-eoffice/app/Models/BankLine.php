<?php

namespace App\Models;

use App\Enums\BankLineStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A credit on a collecting bank's statement, matched to the receipts it pays. */
class BankLine extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['value_date'];

    protected $fillable = ['bank_statement_id', 'bank', 'account', 'value_date', 'reference', 'narration', 'amount', 'status', 'excluded_reason', 'matched_by', 'matched_at', 'line_key'];

    protected function casts(): array
    {
        return ['value_date' => 'date', 'amount' => 'decimal:2', 'status' => BankLineStatus::class, 'matched_at' => 'datetime'];
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function collections(): HasMany
    {
        return $this->hasMany(TaxCollection::class);
    }

    public function matcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }
}
