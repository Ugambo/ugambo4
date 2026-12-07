<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One of the (usually three) years a tax clearance certificate covers. */
class TccYear extends Model
{
    protected $fillable = ['tcc_application_id', 'year', 'income', 'tax_assessed', 'tax_paid', 'receipts'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'income' => 'decimal:2', 'tax_assessed' => 'decimal:2', 'tax_paid' => 'decimal:2'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(TccApplication::class, 'tcc_application_id');
    }
}
