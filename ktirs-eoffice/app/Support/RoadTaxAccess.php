<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\RevenueCentre;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees and works on Road Taxes:
 *  - managers (the Director of Road Taxes, the EC, and anyone with the road taxes manager
 *    role) keep the fee schedule, the plate stock and the agents, approve commission,
 *    explain banking differences, and work at any office;
 *  - road taxes officers (role) work at the offices they belong to (desks included):
 *    vehicles, papers, plates in their office's stock, offences and bank lodgements;
 *  - the ED over Road Taxes, Revenue Accounting, auditors and anyone with "view road
 *    taxes" read every office;
 *  - the heads over an office (its Area Revenue Controller, the Director of Field
 *    Operations, their ED) read that office and explain its banking differences.
 */
final class RoadTaxAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.road_taxes_department', 'RTD'))->first();
    }

    public static function isManager(User $user): bool
    {
        return $user->isEc() || $user->can(Roles::MANAGE_ROAD_TAX)
            || (($d = self::department()) && $d->head_user_id === $user->id);
    }

    public static function seesAll(User $user): bool
    {
        return self::isManager($user) || $user->can(Roles::VIEW_ROAD_TAX)
            || (($d = self::department()) && $d->supervising_ed_id === $user->id);
    }

    /** Offices $user works at as a road taxes officer. @return int[] */
    public static function workOfficeIds(User $user): array
    {
        if (! $user->can(Roles::DO_ROAD_TAX)) {
            return [];
        }

        return RevenueCentre::active()->get()->filter(fn (RevenueCentre $c) => $c->hasMember($user))->pluck('id')->values()->all();
    }

    /** Offices whose heads $user is: the Controller of an area office, the Director or ED over it. @return int[] */
    public static function headedOfficeIds(User $user): array
    {
        $dirs = Directorate::where('head_user_id', $user->id)->orWhere('supervising_ed_id', $user->id)->pluck('id');
        $units = Department::where('head_user_id', $user->id)->pluck('id');

        return RevenueCentre::whereIn('directorate_id', $dirs->all() ?: [0])->orWhereIn('department_id', $units->all() ?: [0])->pluck('id')->all();
    }

    /** @return int[]|null null = every office */
    public static function officeIds(User $user): ?array
    {
        return self::seesAll($user) ? null : array_values(array_unique([...self::workOfficeIds($user), ...self::headedOfficeIds($user)]));
    }

    public static function scope(Builder $query, User $user, string $column = 'revenue_centre_id'): Builder
    {
        $ids = self::officeIds($user);

        return $ids === null ? $query : $query->whereIn($column, $ids ?: [0]);
    }

    public static function canSeeOffice(User $user, ?int $centreId): bool
    {
        $ids = self::officeIds($user);

        return $ids === null || ($centreId !== null && in_array($centreId, $ids, true));
    }

    /** Whether $user may record vehicles, papers, offences and lodgements at that office. */
    public static function canWorkAt(User $user, ?int $centreId): bool
    {
        return $centreId !== null && (self::isManager($user) || in_array($centreId, self::workOfficeIds($user), true));
    }

    /** Offices $user can record at (for form choices). */
    public static function workOffices(User $user)
    {
        $own = self::workOfficeIds($user);
        $rtd = (string) config('eoffice.road_taxes_department', 'RTD');

        // A manager may record anywhere: the offices they work at, and Road Taxes' own, come first
        return RevenueCentre::active()->ordered()->get(['id', 'name', 'code'])
            ->when(! self::isManager($user), fn ($c) => $c->whereIn('id', $own))
            ->sortBy(fn ($c) => in_array($c->id, $own, true) || $c->code === $rtd ? 0 : 1)->values();
    }

    /** Whether $user may explain an office's banking difference: a manager or a head over the office. */
    public static function canExplain(User $user, int $centreId): bool
    {
        return self::isManager($user) || in_array($centreId, self::headedOfficeIds($user), true);
    }

    public static function hasAny(User $user): bool
    {
        $ids = self::officeIds($user);

        return $ids === null || $ids !== [];
    }
}
