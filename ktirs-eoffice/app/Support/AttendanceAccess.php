<?php

namespace App\Support;

use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Models\AttendanceOutsideDuty;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Attendance. Every officer clocks in and out and sees their own days. Heads see the people under them (as
 * HrAccess::isOver), confirm their official duty outside the office and may record attendance for them. HR
 * ("manage attendance", and the head of Human Capital Management) resolves exceptions and corrects days for
 * anyone; the EC and those with "view attendance" (internal audit) read everyone's.
 */
final class AttendanceAccess
{
    public static function isManager(User $user): bool
    {
        return $user->can(Roles::MANAGE_ATTENDANCE) || (HrAccess::department()?->head_user_id === $user->id && $user->id !== null);
    }

    /** @return Collection<int, User> */
    public static function managers(): Collection
    {
        $ids = User::active()->permission(Roles::MANAGE_ATTENDANCE)->pluck('id')->merge(array_filter([HrAccess::department()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->get();
    }

    /** Sets up and approves fingerprint clocks, uploads their files and gives officers device IDs: HR managers and ICT. */
    public static function managesDevices(User $user): bool
    {
        return self::isManager($user) || $user->hasAnyRole([Roles::SUPER_ADMIN, Roles::ICT_MANAGER, Roles::ICT_OFFICER]);
    }

    /** @return Collection<int, User> who is told of a new or silent fingerprint clock */
    public static function deviceKeepers(): Collection
    {
        $ict = User::active()->role([Roles::ICT_MANAGER])->get();

        return $ict->isNotEmpty() ? $ict->merge(self::managers())->unique('id')->values() : self::managers();
    }

    public static function seesAll(User $user): bool
    {
        return self::isManager($user) || $user->can(Roles::VIEW_ATTENDANCE) || $user->isEc();
    }

    /** Sees a register at all (their own people, or everyone). */
    public static function seesRegister(User $user): bool
    {
        return self::seesAll($user) || HrAccess::headsAny($user);
    }

    public static function canSee(User $user, StaffRecord $staff): bool
    {
        return $staff->user_id === $user->id || self::seesAll($user) || HrAccess::isOver($user, $staff);
    }

    /** May record or correct a day for this officer: HR, or a head over them (never for oneself). */
    public static function canRecordFor(User $user, StaffRecord $staff): bool
    {
        return $staff->user_id !== $user->id && (self::isManager($user) || HrAccess::isOver($user, $staff));
    }

    /** Limits a query on staff_records to the officers $user may see in a register. */
    public static function scopeStaff(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $directorates = HrAccess::directorateIds($user);
        $units = HrAccess::unitIds($user);

        return $query->where(fn ($q) => $q->whereIn('directorate_id', $directorates ?: [0])->orWhereIn('department_id', $units ?: [0]));
    }

    /** Ranks that do not clock in (a setting). @return string[] */
    public static function exemptRanks(): array
    {
        return match ((string) Setting::get('attendance_exempt', 'ec')) {
            'none' => [],
            'ec_ed' => [Rank::ExecutiveChairman->value, Rank::ExecutiveDirector->value],
            'ec_ed_director' => [Rank::ExecutiveChairman->value, Rank::ExecutiveDirector->value, Rank::Director->value],
            default => [Rank::ExecutiveChairman->value],
        };
    }

    /** Officers who must clock in: in service, with a login, and not of an exempt rank. */
    public static function mustClockIn(StaffRecord $staff): bool
    {
        return $staff->user_id !== null && $staff->status === StaffStatus::Active
            && ! in_array($staff->rank?->value, self::exemptRanks(), true);
    }

    public static function clockingStaff(): Builder
    {
        return StaffRecord::query()->where('status', StaffStatus::Active->value)->whereNotNull('user_id')
            ->whereNotIn('rank', self::exemptRanks() ?: ['-']);
    }

    /** Whether clocking in is allowed from this address (blank setting: from anywhere). */
    public static function networkAllows(?string $ip): bool
    {
        $list = preg_split('/[\s,]+/', (string) Setting::get('attendance_networks', ''), -1, PREG_SPLIT_NO_EMPTY);

        return $list === [] || ($ip !== null && IpUtils::checkIp($ip, $list));
    }

    /** Who confirms an officer's duty outside the office: their head, else the ED over them, else the EC. */
    public static function confirmerFor(StaffRecord $staff): ?User
    {
        if ($staff->rank === Rank::ExecutiveChairman) {
            return null;
        }
        if ($staff->rank !== Rank::ExecutiveDirector && ($head = HrAccess::immediateHead($staff))) {
            return $head;
        }
        $ed = $staff->directorate?->supervising_ed_id;
        if ($staff->rank !== Rank::ExecutiveDirector && $ed && $ed !== $staff->user_id && ($user = User::active()->find($ed))) {
            return $user;
        }
        $ec = Office::ec();

        return $ec?->id === $staff->user_id ? null : $ec;
    }

    /** Confirms (or not) official duty outside: the confirmer or whoever acts for them, a head over the officer, or the EC. */
    public static function canConfirm(User $user, AttendanceOutsideDuty $duty): bool
    {
        $staff = $duty->staff;
        if ($duty->status !== 'pending' || ! $staff || $staff->user_id === $user->id) {
            return false;
        }

        return $duty->confirmer_id === $user->id || ($duty->confirmer && $user->canActFor($duty->confirmer))
            || HrAccess::isOver($user, $staff) || $user->isEc();
    }
}
