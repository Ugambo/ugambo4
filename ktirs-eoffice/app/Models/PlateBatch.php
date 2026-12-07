<?php

namespace App\Models;

use App\Enums\PlateCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A delivery of number plates received at headquarters (from the Store or the supplier). */
class PlateBatch extends Model
{
    protected $fillable = ['reference', 'received_on', 'category', 'description', 'quantity', 'note', 'received_by'];

    protected function casts(): array
    {
        return ['category' => PlateCategory::class, 'received_on' => 'date', 'quantity' => 'integer'];
    }

    public function plates(): HasMany
    {
        return $this->hasMany(Plate::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
