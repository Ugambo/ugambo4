<?php

namespace App\Models;

use App\Enums\LicenceKind;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A software licence, subscription, domain or support contract that must be renewed. */
class IctLicence extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['starts_on', 'expires_on'];

    protected $fillable = ['name', 'kind', 'vendor', 'reference', 'seats', 'starts_on', 'expires_on', 'cost', 'responsible_id', 'notes', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'expires_on' => 'date', 'cost' => 'decimal:2', 'seats' => 'integer', 'is_active' => 'boolean', 'kind' => LicenceKind::class];
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(IctLicenceRenewal::class)->latest('id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Days until it expires (negative once expired). */
    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->expires_on, false);
    }

    /** expired, expiring (within the notice period), current, or lapsed (no longer renewed). */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'lapsed',
            $this->daysLeft() < 0 => 'expired',
            $this->daysLeft() <= (int) Setting::get('ict_licence_notice_days', 30) => 'expiring',
            default => 'current',
        };
    }

    public function stateLabel(): string
    {
        $d = $this->daysLeft();

        return match ($this->state()) {
            'lapsed' => 'Not renewed',
            'expired' => 'Expired '.abs($d).' day'.(abs($d) === 1 ? '' : 's').' ago',
            'expiring' => $d === 0 ? 'Expires today' : 'Expires in '.$d.' day'.($d === 1 ? '' : 's'),
            default => 'Current',
        };
    }

    public function stateClasses(): string
    {
        return match ($this->state()) {
            'lapsed' => 'bg-gray-100 text-gray-600',
            'expired' => 'bg-red-100 text-red-800',
            'expiring' => 'bg-gold-100 text-gold-900',
            default => 'bg-brand-100 text-brand-800',
        };
    }
}
