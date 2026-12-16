<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RevenueForecastLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['tax_head_id', 'label', 'base_amount', 'low', 'expected', 'high', 'note', 'sort_order'];

    protected function casts(): array
    {
        return ['base_amount' => 'decimal:2', 'low' => 'decimal:2', 'expected' => 'decimal:2', 'high' => 'decimal:2'];
    }

    public function taxHead(): BelongsTo
    {
        return $this->belongsTo(TaxHead::class);
    }
}
