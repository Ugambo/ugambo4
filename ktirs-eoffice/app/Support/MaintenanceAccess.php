<?php

namespace App\Support;

use App\Models\FixedAsset;
use App\Models\IctAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Who keeps the maintenance log: Procurement's officers for fixed assets (generators, plant, buildings, furniture,
 * office equipment) and ICT's officers for ICT equipment. Whoever may see the asset sees its log.
 */
final class MaintenanceAccess
{
    public static function canSee(User $user, Model $asset): bool
    {
        return match (true) {
            $asset instanceof FixedAsset => ProcurementAccess::canSeeAsset($user, $asset),
            $asset instanceof IctAsset => IctAccess::canSeeAsset($user, $asset),
            default => false,
        };
    }

    public static function canRecord(User $user, Model $asset): bool
    {
        return match (true) {
            $asset instanceof FixedAsset => ProcurementAccess::isOfficer($user),
            $asset instanceof IctAsset => IctAccess::isOfficer($user),
            default => false,
        };
    }

    /** Sees the costs: for ICT equipment only those who see the register's figures. */
    public static function seesCosts(User $user, Model $asset): bool
    {
        return $asset instanceof IctAsset ? $user->canSeeIctRegister() : true;
    }

    public static function url(Model $asset): string
    {
        return $asset instanceof IctAsset ? route('ict.assets.show', $asset) : route('procurement.assets.show', $asset);
    }

    public static function logName(Model $asset): string
    {
        return $asset instanceof IctAsset ? 'ict' : 'procurement';
    }
}
