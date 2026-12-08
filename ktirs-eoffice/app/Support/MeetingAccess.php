<?php

namespace App\Support;

use App\Enums\MeetingStatus;
use App\Enums\Rank;
use App\Models\Committee;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees and runs meetings. A committee's chair and secretary run its meetings; its members (and
 * anyone invited) see a meeting once its notice is sent; the EC sees every meeting. Whoever chaired a
 * meeting approves its minutes. The owner of an action point sees it, with the decision behind it.
 * Directors and above set up committees they chair; those who manage the organisation set up any.
 */
final class MeetingAccess
{
    public static function seesAll(User $user): bool
    {
        return $user->rank === Rank::ExecutiveChairman;
    }

    public static function canCreateCommittee(User $user): bool
    {
        return $user->rank->canApprove() || $user->can(Roles::MANAGE_ORG);
    }

    public static function canEditCommittee(User $user, Committee $committee): bool
    {
        return $committee->runs($user) || $user->can(Roles::MANAGE_ORG);
    }

    public static function canSeeCommittee(User $user, Committee $committee): bool
    {
        return self::seesAll($user) || self::canEditCommittee($user, $committee) || $committee->members()->whereKey($user->id)->exists();
    }

    public static function scopeCommittees(Builder $query, User $user): Builder
    {
        if (self::seesAll($user) || $user->can(Roles::MANAGE_ORG)) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('chair_id', $user->id)->orWhere('secretary_id', $user->id)
            ->orWhereHas('members', fn ($m) => $m->whereKey($user->id)));
    }

    /** The chair or the secretary of the meeting's committee. */
    public static function runs(User $user, Meeting $meeting): bool
    {
        return $meeting->committee->runs($user);
    }

    /** Whoever chairs (or chaired) the meeting: the committee's chair unless someone else stood in. */
    public static function chairs(User $user, Meeting $meeting): bool
    {
        return ($meeting->chaired_by ?? $meeting->committee->chair_id) === $user->id;
    }

    public static function canSeeMeeting(User $user, Meeting $meeting): bool
    {
        if (self::seesAll($user) || self::runs($user, $meeting) || self::chairs($user, $meeting)) {
            return true;
        }

        return $meeting->status !== MeetingStatus::Draft
            && ($meeting->attendees()->where('user_id', $user->id)->exists() || $meeting->committee->members()->whereKey($user->id)->exists());
    }

    public static function scopeMeetings(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('chaired_by', $user->id)
            ->orWhereHas('committee', fn ($c) => $c->where('chair_id', $user->id)->orWhere('secretary_id', $user->id))
            ->orWhere(fn ($w) => $w->where('status', '!=', MeetingStatus::Draft->value)->where(fn ($o) => $o
                ->whereHas('attendees', fn ($a) => $a->where('user_id', $user->id))
                ->orWhereHas('committee.members', fn ($m) => $m->whereKey($user->id)))));
    }

    public static function canSeeAction(User $user, MeetingAction $action): bool
    {
        return $action->owner_id === $user->id || self::canSeeMeeting($user, $action->meeting);
    }

    /** Action points whose minutes are approved, that the user owns or whose meeting they see. */
    public static function scopeActions(Builder $query, User $user): Builder
    {
        $query->live();
        if (self::seesAll($user)) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereHas('meeting', fn ($m) => self::scopeMeetings($m, $user)));
    }

    /** Committees whose meetings the user runs (for the reports), or all of them for the EC. */
    public static function runsAny(User $user): bool
    {
        return self::seesAll($user) || Committee::where('chair_id', $user->id)->orWhere('secretary_id', $user->id)->exists();
    }

    public static function scopeRunCommittees(Builder $query, User $user): Builder
    {
        return self::seesAll($user) ? $query : $query->where(fn ($q) => $q->where('chair_id', $user->id)->orWhere('secretary_id', $user->id));
    }
}
