<?php

namespace App\Models;

use App\Enums\TaxpayerType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A taxpayer, typed in (or imported) until the tax management system is linked. */
class Taxpayer extends Model
{
    use LogsActivity;

    protected $fillable = ['tin', 'name', 'type', 'phone', 'email', 'address', 'rc_number', 'revenue_centre_id', 'is_active', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['type' => TaxpayerType::class, 'is_active' => 'boolean'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }

    public function collections(): HasMany
    {
        return $this->hasMany(TaxCollection::class);
    }

    public function tccApplications(): HasMany
    {
        return $this->hasMany(TccApplication::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function serviceCases(): HasMany
    {
        return $this->hasMany(ServiceCase::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** "Name (TIN)" for lists. */
    public function label(): string
    {
        return $this->name.($this->tin ? ' ('.$this->tin.')' : '');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logExcept(['created_by'])->logOnlyDirty()->useLogName('tax_admin');
    }
}
