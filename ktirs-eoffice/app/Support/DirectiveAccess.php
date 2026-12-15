<?php

namespace App\Support;

use App\Models\Directive;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Directives and tasks follow the structure. The EC may direct anyone; an ED the departments they supervise; a
 * Director their department; a head their unit and the units under it. A P.A. or anyone acting for a principal
 * (a current delegation) issues and follows up in the principal's name. Anyone may keep tasks for themselves.
 */
final class DirectiveAccess
{
    /** May $issuer give a directive or task to $target? */
    public static function canDirect(User $issuer, User $target): bool
    {
        if ($target->is($issuer) || ! $target->is_active) {
            return false;
        }
        if ($issuer->isEc()) {
            return true;
        }

        return ($target->directorate_id && in_array((int) $target->directorate_id, HrAccess::directorateIds($issuer), true))
            || ($target->department_id && in_array((int) $target->department_id, HrAccess::unitIds($issuer), true));
    }

    /** Officers $issuer may direct. */
    public static function recipients(User $issuer): Builder
    {
        $q = User::query()->active()->whereKeyNot($issuer->id)->orderBy('name');
        if ($issuer->isEc()) {
            return $q;
        }
        $directorates = HrAccess::directorateIds($issuer);
        $units = HrAccess::unitIds($issuer);

        return $q->where(fn ($w) => $w->whereIn('directorate_id', $directorates ?: [0])->orWhereIn('department_id', $units ?: [0]));
    }

    /** Gives directives at all: the EC, EDs, Directors and heads of units. */
    public static function issues(User $user): bool
    {
        return $user->isEc() || $user->isEd() || HrAccess::headsAny($user);
    }

    /** Whom $user may issue for: themselves (if they issue) and the principals they act for who issue. @return \Illuminate\Support\Collection<int, User> */
    public static function issuersFor(User $user): Collection
    {
        return collect([$user])->merge($user->currentPrincipals())->filter(fn (User $u) => self::issues($u))->unique('id')->values();
    }

    /** May $user act as the issuer (the issuer, or acting for them)? */
    public static function manages(User $user, Directive $directive): bool
    {
        return $directive->issued_by === $user->id || ($directive->issuer && $user->canActFor($directive->issuer));
    }

    public static function canSee(User $user, Directive $directive): bool
    {
        return self::manages($user, $directive) || $user->isEc()
            || $directive->assignments->contains(fn ($a) => $a->user_id === $user->id || ($a->user && $user->canActFor($a->user)));
    }

    /** Directives $user may see in the lists. */
    public static function scopeVisible(Builder $query, User $user): Builder
    {
        if ($user->isEc()) {
            return $query;
        }
        $ids = collect([$user->id])->merge($user->currentPrincipals()->modelKeys())->all();

        return $query->where(fn ($q) => $q->whereIn('issued_by', $ids)->orWhereHas('assignments', fn ($a) => $a->whereIn('user_id', $ids)));
    }

    // ------------------------------------------------------------------ tasks

    public static function canAssign(User $by, User $to): bool
    {
        return $to->is($by) || self::canDirect($by, $to);
    }

    /** Whoever gave the task (or acts for them). */
    public static function managesTask(User $user, Task $task): bool
    {
        return $task->assigned_by === $user->id || ($task->assigner && $user->canActFor($task->assigner));
    }

    /** The officer doing the task (or acting for them). */
    public static function doesTask(User $user, Task $task): bool
    {
        return $task->assigned_to === $user->id || ($task->assignee && ! $task->isPersonal() && $user->canActFor($task->assignee));
    }

    public static function canSeeTask(User $user, Task $task): bool
    {
        if (self::managesTask($user, $task) || self::doesTask($user, $task)) {
            return true;
        }
        if ($task->isPersonal()) {
            return false; // a personal to-do is the officer's own
        }

        return $user->isEc() || ($task->assignee && self::canDirect($user, $task->assignee));
    }

    /** Tasks of the people under $user (not personal ones). */
    public static function scopeTeam(Builder $query, User $user): Builder
    {
        $query->whereColumn('assigned_to', '!=', 'assigned_by')->where('assigned_to', '!=', $user->id);
        if ($user->isEc()) {
            return $query;
        }

        return $query->whereIn('assigned_to', self::recipients($user)->select('users.id'));
    }
}
