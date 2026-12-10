<?php

namespace App\Support;

use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\StaffRecord;
use App\Models\User;

/**
 * What discipline and training share: Human Capital Management (HCMD, a setting) and who is over an officer.
 * An officer's heads are the head of their unit (and of the units above it), the Director of their
 * department and the ED over it.
 */
final class HrAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.hr_department', 'HCMD'))->first();
    }

    /** The head of Human Capital Management. */
    public static function head(): ?User
    {
        $id = self::department()?->head_user_id;

        return $id ? User::active()->find($id) : null;
    }

    public static function chairman(): ?User
    {
        return User::active()->where('rank', Rank::ExecutiveChairman->value)->orderBy('id')->first();
    }

    /** Departments $user heads, or supervises as ED. @return int[] */
    public static function directorateIds(User $user): array
    {
        return Directorate::where('head_user_id', $user->id)->orWhere('supervising_ed_id', $user->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Units $user heads, with the units and desks under them. @return int[] */
    public static function unitIds(User $user): array
    {
        $units = Department::where('head_user_id', $user->id)->pluck('id');

        return $units->isEmpty() ? [] : $units->merge(Department::whereIn('parent_id', $units)->pluck('id'))->unique()->map(fn ($id) => (int) $id)->values()->all();
    }

    public static function headsAny(User $user): bool
    {
        return self::directorateIds($user) !== [] || self::unitIds($user) !== [];
    }

    /** Is $user over $staff: head of their unit or of a unit above it, Director of their department, or ED over it? Never over oneself. */
    public static function isOver(User $user, StaffRecord $staff): bool
    {
        if ($staff->user_id === $user->id) {
            return false;
        }

        return in_array((int) $staff->directorate_id, self::directorateIds($user), true)
            || ($staff->department_id && in_array((int) $staff->department_id, self::unitIds($user), true));
    }

    /**
     * The officer's immediate head: the head of their unit (or of the office above a desk), else the Director of
     * their department; null for Directors and above, or when nobody is recorded.
     */
    public static function immediateHead(StaffRecord $staff): ?User
    {
        if ($staff->rank && $staff->rank->level() <= Rank::Director->level()) {
            return null;
        }
        $unit = $staff->department;
        $seen = 0;
        while ($unit && $seen++ < 5) {
            if ($unit->head_user_id && $unit->head_user_id !== $staff->user_id && ($head = User::active()->find($unit->head_user_id))) {
                return $head;
            }
            $unit = $unit->parent_id ? Department::find($unit->parent_id) : null;
        }
        $director = $staff->directorate?->head_user_id;

        return $director && $director !== $staff->user_id ? User::active()->find($director) : null;
    }
}
