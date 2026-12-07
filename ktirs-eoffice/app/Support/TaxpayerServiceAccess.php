<?php

namespace App\Support;

use App\Models\RevenueCentre;
use App\Models\ServiceCase;
use App\Models\User;
use App\Support\Concerns\OfficeScopedAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who sees and works on Taxpayer Service (see OfficeScopedAccess). The department has no revenue
 * office of its own: its desk at headquarters is "office null". Officers in the Taxpayer Service
 * department work at that desk and, as the hub, see and record cases for every office; officers on
 * an Area Revenue Office's desk work at that office. Managers (the Director, the EC, the manager
 * role) reassign and reopen any case. Anyone a case is assigned or referred to sees it and works on it.
 */
final class TaxpayerServiceAccess
{
    use OfficeScopedAccess {
        seesAll as private officeSeesAll;
    }

    protected static function departmentCode(): string
    {
        return (string) config('eoffice.taxpayer_service_department', 'TSD');
    }

    protected static function managePermission(): string
    {
        return Roles::MANAGE_TAXPAYER_SERVICE;
    }

    protected static function doPermission(): string
    {
        return Roles::DO_TAXPAYER_SERVICE;
    }

    protected static function viewPermission(): string
    {
        return Roles::VIEW_TAXPAYER_SERVICE;
    }

    /** An officer of the Taxpayer Service department itself (the desk at headquarters). */
    public static function isHqOfficer(User $user): bool
    {
        $dept = self::department();

        return $dept !== null && $user->can(Roles::DO_TAXPAYER_SERVICE) && (int) $user->directorate_id === $dept->id;
    }

    public static function seesAll(User $user): bool
    {
        return self::officeSeesAll($user) || self::isHqOfficer($user);
    }

    /** Whether $user may record work at that office (null = the desk at headquarters). */
    public static function canWorkAt(User $user, ?int $centreId): bool
    {
        if (self::isManager($user) || self::isHqOfficer($user)) {
            return true;
        }

        return $centreId !== null && in_array($centreId, self::workOfficeIds($user), true);
    }

    /** Whether $user may record at the desk at headquarters. */
    public static function worksAtHq(User $user): bool
    {
        return self::isManager($user) || self::isHqOfficer($user);
    }

    /** Area offices $user may record at (the desk at headquarters is offered separately, see worksAtHq). */
    public static function workOffices(User $user): Collection
    {
        $all = self::isManager($user) || self::isHqOfficer($user);
        $own = self::workOfficeIds($user);

        return RevenueCentre::active()->ordered()->get(['id', 'name', 'code'])
            ->when(! $all, fn ($c) => $c->whereIn('id', $own))->values();
    }

    public static function canRecord(User $user): bool
    {
        return self::worksAtHq($user) || self::workOfficeIds($user) !== [];
    }

    /** Cases at offices $user sees, and those assigned to or opened by them. */
    public static function scopeCases(Builder $query, User $user): Builder
    {
        $ids = self::officeIds($user);
        if ($ids === null) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereIn('revenue_centre_id', $ids ?: [0])->orWhere('assigned_to', $user->id)->orWhere('created_by', $user->id));
    }

    public static function canSeeCase(User $user, ServiceCase $case): bool
    {
        return self::canSeeOffice($user, $case->revenue_centre_id) || $case->assigned_to === $user->id || $case->created_by === $user->id;
    }

    /** Works on the case: adds notes, refers it on, resolves it. */
    public static function canHandle(User $user, ServiceCase $case): bool
    {
        return $case->assigned_to === $user->id || self::canWorkAt($user, $case->revenue_centre_id);
    }

    /** Whether $user sees anything here: an office, or cases assigned to them. */
    public static function hasAny(User $user): bool
    {
        $ids = self::officeIds($user);

        return $ids === null || $ids !== [];
    }
}
