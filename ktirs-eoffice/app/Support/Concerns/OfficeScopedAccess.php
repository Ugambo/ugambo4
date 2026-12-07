<?php

namespace App\Support\Concerns;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\RevenueCentre;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Office-based access for a department module (Road Taxes, Tax Administration…):
 *  - managers: the EC, the department's Director, and anyone with the manage permission;
 *    they work at any office;
 *  - officers (the "do" permission) work at the revenue offices they belong to (desks included);
 *  - the department's supervising ED and anyone with the view permission read every office;
 *  - the heads over an office (its Area Revenue Controller, the Director and ED over it) read it.
 */
trait OfficeScopedAccess
{
    /** The department's code in config, e.g. "RTD". */
    abstract protected static function departmentCode(): string;

    abstract protected static function managePermission(): string;

    abstract protected static function doPermission(): string;

    abstract protected static function viewPermission(): string;

    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', static::departmentCode())->first();
    }

    public static function isManager(User $user): bool
    {
        return $user->isEc() || $user->can(static::managePermission())
            || (($d = static::department()) && $d->head_user_id === $user->id);
    }

    public static function seesAll(User $user): bool
    {
        return static::isManager($user) || $user->can(static::viewPermission())
            || (($d = static::department()) && $d->supervising_ed_id === $user->id);
    }

    /** Offices $user works at as an officer. @return int[] */
    public static function workOfficeIds(User $user): array
    {
        if (! $user->can(static::doPermission())) {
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
        return static::seesAll($user) ? null : array_values(array_unique([...static::workOfficeIds($user), ...static::headedOfficeIds($user)]));
    }

    public static function scope(Builder $query, User $user, string $column = 'revenue_centre_id'): Builder
    {
        $ids = static::officeIds($user);

        return $ids === null ? $query : $query->whereIn($column, $ids ?: [0]);
    }

    public static function canSeeOffice(User $user, ?int $centreId): bool
    {
        $ids = static::officeIds($user);

        return $ids === null || ($centreId !== null && in_array($centreId, $ids, true));
    }

    /** Whether $user may record work at that office. */
    public static function canWorkAt(User $user, ?int $centreId): bool
    {
        return $centreId !== null && (static::isManager($user) || in_array($centreId, static::workOfficeIds($user), true));
    }

    /** Offices $user can record at (for form choices): their own, and the department's own, first. */
    public static function workOffices(User $user)
    {
        $own = static::workOfficeIds($user);
        $code = static::departmentCode();

        return RevenueCentre::active()->ordered()->get(['id', 'name', 'code'])
            ->when(! static::isManager($user), fn ($c) => $c->whereIn('id', $own))
            ->sortBy(fn ($c) => in_array($c->id, $own, true) || $c->code === $code ? 0 : 1)->values();
    }

    /** A manager or a head over the office: explains differences, decides what officers cannot. */
    public static function canExplain(User $user, int $centreId): bool
    {
        return static::isManager($user) || in_array($centreId, static::headedOfficeIds($user), true);
    }

    /** Active managers to notify (not the EC, who is told only of what needs them). @return \Illuminate\Support\Collection<int, User> */
    public static function managers()
    {
        $head = static::department()?->head_user_id;

        return User::active()->permission(static::managePermission())->get()
            ->merge(User::active()->whereKey($head ?? 0)->get())->reject(fn (User $u) => $u->isEc())->unique('id')->values();
    }

    /** Officers who work at an office, and the heads over it. @return \Illuminate\Support\Collection<int, User> */
    public static function peopleAt(int $centreId)
    {
        $office = RevenueCentre::find($centreId);
        if (! $office) {
            return collect();
        }

        return User::active()->permission(static::doPermission())->get()->filter(fn (User $u) => $office->hasMember($u));
    }

    public static function hasAny(User $user): bool
    {
        $ids = static::officeIds($user);

        return $ids === null || $ids !== [];
    }
}
