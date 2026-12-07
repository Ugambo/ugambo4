<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The explanation of a day whose banking does not match an office's collections. */
class RoadTaxDay extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['day'];

    protected $fillable = ['revenue_centre_id', 'day', 'collected', 'banked', 'note', 'explained_by'];

    protected function casts(): array
    {
        return ['day' => 'date', 'collected' => 'decimal:2', 'banked' => 'decimal:2'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function explainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'explained_by');
    }
}
