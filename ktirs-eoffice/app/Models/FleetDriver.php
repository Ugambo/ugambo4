<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use App\Support\ExpiryState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A member of staff cleared to drive the Service's vehicles, with their driver's licence. */
class FleetDriver extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['licence_expires_on'];

    protected $fillable = ['user_id', 'licence_number', 'licence_class', 'licence_expires_on', 'is_active', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['licence_expires_on' => 'date', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(TripRequest::class, 'driver_id', 'user_id')->latest('departs_at');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->whereHas('user', fn ($u) => $u->where('is_active', true));
    }

    public function licenceState(): string
    {
        return ExpiryState::of($this->licence_expires_on);
    }

    public function licenceLabel(): string
    {
        return ExpiryState::label($this->licence_expires_on);
    }

    public function licenceClasses(): string
    {
        return ExpiryState::classes($this->licence_expires_on);
    }
}
