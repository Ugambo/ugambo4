<?php

namespace App\Support;

use App\Models\Directorate;
use App\Models\RevenueCentre;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which revenue offices a person sees: all of them for Revenue Accounting,
 * revenue auditors and the EC; for an ED or Director, the offices under the
 * departments they lead; for anyone else, the office they work in.
 */
final class RevenueAccess
{
    /** @return int[]|null null = every office */
    public static function centreIds(User $user): ?array
    {
        if ($user->isEc() || $user->can(Roles::MANAGE_REVENUE) || $user->can(Roles::VIEW_REVENUE)) {
            return null;
        }
        $led = Directorate::where('head_user_id', $user->id)->orWhere('supervising_ed_id', $user->id)->pluck('id')->all();
        $ids = RevenueCentre::whereIn('directorate_id', $led ?: [0])->pluck('id')->all();
        foreach (RevenueCentre::where('directorate_id', $user->directorate_id ?? 0)->get() as $centre) {
            if ($centre->hasMember($user)) {
                $ids[] = $centre->id;
            }
        }

        return array_values(array_unique($ids));
    }

    public static function scope(Builder $query, User $user, string $column = 'revenue_centre_id'): Builder
    {
        $ids = self::centreIds($user);

        return $ids === null ? $query : $query->whereIn($column, $ids ?: [0]);
    }

    public static function canSee(User $user, RevenueCentre $centre): bool
    {
        $ids = self::centreIds($user);

        return $ids === null || in_array($centre->id, $ids, true);
    }

    /** Whether the Revenue menu shows at all. */
    public static function hasAny(User $user): bool
    {
        $ids = self::centreIds($user);

        return $ids === null || $ids !== [];
    }

    /** Offices whose return $user may prepare: staff of the office, its Controller, or its Director. @return \Illuminate\Support\Collection<int, RevenueCentre> */
    public static function preparable(User $user)
    {
        return RevenueCentre::active()->with('unit.head', 'directorate.head')->ordered()->get()
            ->filter(fn (RevenueCentre $c) => $c->hasMember($user) || $c->submitter()?->is($user))->values();
    }
}
