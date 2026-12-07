<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A renewal of a licence or subscription: the new period, what it cost and the order or receipt. */
class IctLicenceRenewal extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['previous_expiry', 'starts_on', 'expires_on'];

    protected $fillable = ['ict_licence_id', 'previous_expiry', 'starts_on', 'expires_on', 'cost', 'reference', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['previous_expiry' => 'date', 'starts_on' => 'date', 'expires_on' => 'date', 'cost' => 'decimal:2'];
    }

    public function licence(): BelongsTo
    {
        return $this->belongsTo(IctLicence::class, 'ict_licence_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
