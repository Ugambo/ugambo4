<?php

namespace App\Models\Concerns;

use App\Models\AssetMaintenance;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A maintenance log and a service schedule, for fixed assets and ICT equipment. */
trait HasMaintenance
{
    public function maintenance(): MorphMany
    {
        return $this->morphMany(AssetMaintenance::class, 'maintainable')->orderByDesc('done_on')->orderByDesc('id');
    }

    /** Due for service within the notice period, or already late. */
    public function scopeServiceDue(Builder $query, ?int $days = null): Builder
    {
        return $query->whereNotNull('next_service_on')
            ->where('next_service_on', '<=', today()->addDays($days ?? self::serviceNoticeDays())->toDateString());
    }

    public static function serviceNoticeDays(): int
    {
        return (int) Setting::get('asset_service_notice_days', 14);
    }

    public function isServiceDue(): bool
    {
        return $this->next_service_on !== null && $this->next_service_on->lte(today()->addDays(self::serviceNoticeDays()));
    }

    public function isServiceLate(): bool
    {
        return $this->next_service_on !== null && $this->next_service_on->lt(today());
    }
}
