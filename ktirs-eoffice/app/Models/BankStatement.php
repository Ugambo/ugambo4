<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One import of a collecting bank's statement (credits to a revenue account). */
class BankStatement extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['period_from', 'period_to'];

    protected $fillable = ['bank', 'account', 'period_from', 'period_to', 'file_name', 'lines', 'total', 'imported_by'];

    protected function casts(): array
    {
        return ['period_from' => 'date', 'period_to' => 'date', 'total' => 'decimal:2', 'lines' => 'integer'];
    }

    public function bankLines(): HasMany
    {
        return $this->hasMany(BankLine::class);
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}
