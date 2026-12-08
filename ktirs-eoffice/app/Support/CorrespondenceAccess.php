<?php

namespace App\Support;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\Document;
use App\Models\ReplyTracker;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who follows up replies. Offices are the EC's and each ED's: the principal and their P.A.s run the
 * office's trackers (open, chase, change the due date, give to someone else, close). The officer a
 * reply is given to sees it and records progress. The Executive Chairman sees every office's.
 */
final class CorrespondenceAccess
{
    /** @return int[] the offices (principal user ids) this person runs */
    public static function offices(User $user): array
    {
        if ($user->isEc() || $user->isEd()) {
            return [$user->id];
        }

        return $user->isPa() ? [(int) $user->pa_to_id] : [];
    }

    public static function seesAll(User $user): bool
    {
        return $user->isEc();
    }

    public static function runsAny(User $user): bool
    {
        return self::offices($user) !== [];
    }

    public static function runsOffice(User $user, ?int $officeId): bool
    {
        return $officeId !== null && (self::seesAll($user) || in_array($officeId, self::offices($user), true));
    }

    /** The office a letter belongs to. */
    public static function officeFor(Document $doc): ?int
    {
        if ($doc->office_id) {
            return (int) $doc->office_id;
        }
        $person = $doc->type === DocumentType::Incoming ? $doc->addressedTo : $doc->creator;

        return $person ? Office::principalFor($person)?->id : Office::ec()?->id;
    }

    /** May this person start following up a reply on this letter? */
    public static function canTrack(User $user, Document $doc): bool
    {
        if ($doc->isDraft() || ! in_array($doc->type, [DocumentType::Incoming, DocumentType::Outgoing], true)) {
            return false;
        }
        if ($doc->type === DocumentType::Outgoing && $doc->status !== DocumentStatus::Approved && ! $doc->latestDispatch) {
            return false;
        }

        return self::runsOffice($user, self::officeFor($doc));
    }

    public static function canManage(User $user, ReplyTracker $tracker): bool
    {
        return self::runsOffice($user, $tracker->office_id);
    }

    public static function canSee(User $user, ReplyTracker $tracker): bool
    {
        return self::canManage($user, $tracker) || $tracker->officer_id === $user->id;
    }

    /** May record progress (a note): those who run the office and the officer. */
    public static function canNote(User $user, ReplyTracker $tracker): bool
    {
        return self::canSee($user, $tracker);
    }

    public static function scope(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $offices = self::offices($user);

        return $query->where(fn ($q) => $q->where('officer_id', $user->id)->when($offices, fn ($w) => $w->orWhereIn('office_id', $offices)));
    }

    /** Only those of the offices this person runs (the EC: all). */
    public static function scopeRun(Builder $query, User $user): Builder
    {
        return self::seesAll($user) ? $query : $query->whereIn('office_id', self::offices($user) ?: [0]);
    }
}
