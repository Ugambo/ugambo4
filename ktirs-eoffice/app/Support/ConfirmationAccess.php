<?php

namespace App\Support;

use App\Models\Confirmation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who does what in confirmation of appointment. HR (the "manage appraisal and promotion" permission
 * and the head of Human Capital Management) keeps the due list, asks the head for the report and
 * recommends; the approver (the EC, or the head of Human Capital Management, as set) decides. The
 * officer's head writes the report. Heads over the officer read the record; the officer sees it,
 * and the letter, once it is decided.
 */
final class ConfirmationAccess
{
    public static function isHr(User $user): bool
    {
        return AppraisalAccess::isManager($user);
    }

    public static function isApprover(User $user): bool
    {
        return Setting::get('hr_confirmation_approver', 'ec') === 'director'
            ? HrAccess::department()?->head_user_id === $user->id
            : $user->isEc();
    }

    public static function approver(): ?User
    {
        return Setting::get('hr_confirmation_approver', 'ec') === 'director' ? HrAccess::head() : HrAccess::chairman();
    }

    public static function approverTitle(): string
    {
        return Setting::get('hr_confirmation_approver', 'ec') === 'director' ? 'the Director of Human Capital Management' : 'the Executive Chairman';
    }

    public static function seesAll(User $user): bool
    {
        return self::isHr($user) || self::isApprover($user) || $user->isEc();
    }

    public static function scope(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $dirs = HrAccess::directorateIds($user);
        $units = HrAccess::unitIds($user);

        return $query->where(fn ($q) => $q->where('reporter_id', $user->id)
            ->orWhere(fn ($o) => $o->where('user_id', $user->id)->where('status', 'decided'))
            ->orWhereHas('staff', fn ($s) => $s->where('user_id', '!=', $user->id)
                ->where(fn ($u) => $u->whereIn('directorate_id', $dirs ?: [0])->orWhereIn('department_id', $units ?: [0]))));
    }

    public static function canSee(User $user, Confirmation $c): bool
    {
        if (self::seesAll($user) || $c->reporter_id === $user->id) {
            return true;
        }
        if ($c->user_id === $user->id || $c->staff?->user_id === $user->id) {
            return $c->decision !== null;
        }

        return $c->staff && HrAccess::isOver($user, $c->staff);
    }

    /** The officer sees the decision and the letter, not the head's scores and comments. */
    public static function seesReport(User $user, Confirmation $c): bool
    {
        return $c->user_id !== $user->id && $c->staff?->user_id !== $user->id;
    }

    public static function canReport(User $user, Confirmation $c): bool
    {
        return $c->reporter_id === $user->id && $c->status->value === 'report_requested' && $c->staff?->user_id !== $user->id;
    }

    /** Sees the Confirmation tab. */
    public static function seesMenu(User $user): bool
    {
        return self::seesAll($user) || Confirmation::where('reporter_id', $user->id)->exists();
    }
}
