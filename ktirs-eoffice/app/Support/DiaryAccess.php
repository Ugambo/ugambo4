<?php

namespace App\Support;

use App\Enums\Rank;
use App\Models\AppointmentRequest;
use App\Models\DiaryEntry;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Support\Collection;

/**
 * Who keeps and sees the office diaries. Each EC's and ED's office keeps its own diary and visitors
 * register: the principal and their P.A.s. The Executive Chairman, and the EC's P.A.s for them, can also
 * book, change and cancel in the EDs' diaries (the ED's office is told). Registry's front desk signs
 * visitors in for any office and signs them out; the office records what happened. Staff invited to an engagement see it; anyone may
 * ask an office for an appointment.
 */
final class DiaryAccess
{
    /** @return int[] the offices (principal user ids) this person keeps the diary of */
    public static function offices(User $user): array
    {
        return CorrespondenceAccess::offices($user);
    }

    public static function runsAny(User $user): bool
    {
        return self::offices($user) !== [];
    }

    public static function runsOffice(User $user, ?int $officeId): bool
    {
        return $officeId !== null && in_array($officeId, self::offices($user), true);
    }

    /** The EC, or one of the EC's P.A.s: they keep the EC's diary and may work in the EDs' diaries. */
    public static function actsForEc(User $user): bool
    {
        return $user->isEc()
            || ($user->isPa() && User::whereKey($user->pa_to_id)->where('rank', Rank::ExecutiveChairman->value)->exists());
    }

    /** May book, change and cancel in this office's diary: the office itself, or the EC's office in any office. */
    public static function keepsDiary(User $user, ?int $officeId): bool
    {
        return self::runsOffice($user, $officeId)
            || ($officeId !== null && self::actsForEc($user) && self::principals()->contains('id', $officeId));
    }

    /** Registry's front desk: signs visitors in for every office, and out. */
    public static function isFrontDesk(User $user): bool
    {
        return $user->isRegistry();
    }

    public static function canSignIn(User $user, ?int $officeId): bool
    {
        return self::runsOffice($user, $officeId)
            || ($officeId !== null && self::isFrontDesk($user) && self::principals()->contains('id', $officeId));
    }

    public static function canSignOut(User $user, Visitor $visitor): bool
    {
        return self::canLogVisitor($user, $visitor) || self::isFrontDesk($user);
    }

    public static function canView(User $user, ?int $officeId): bool
    {
        return self::runsOffice($user, $officeId) || ($officeId !== null && self::actsForEc($user));
    }

    /** @return Collection<int, User> the offices this person can open the diary of, the EC's first */
    public static function viewableOffices(User $user): Collection
    {
        $ids = self::actsForEc($user) ? self::principals()->pluck('id')->all() : self::offices($user);

        return self::principals()->whereIn('id', $ids)->values();
    }

    /** @return Collection<int, User> every office: the EC and the EDs */
    public static function principals(): Collection
    {
        return User::active()->whereIn('rank', [Rank::ExecutiveChairman->value, Rank::ExecutiveDirector->value])
            ->orderByRaw("case rank when 'ec' then 0 else 1 end")->orderBy('name')->get();
    }

    public static function canSeeEntry(User $user, DiaryEntry $entry): bool
    {
        return self::canView($user, $entry->office_id) || $entry->attendees()->whereKey($user->id)->exists()
            || ($entry->request && $entry->request->requested_by === $user->id);
    }

    public static function canManageEntry(User $user, DiaryEntry $entry): bool
    {
        return self::keepsDiary($user, $entry->office_id);
    }

    public static function canAnswer(User $user, AppointmentRequest $request): bool
    {
        return self::runsOffice($user, $request->office_id);
    }

    public static function canSeeRequest(User $user, AppointmentRequest $request): bool
    {
        return self::canView($user, $request->office_id) || $request->requested_by === $user->id;
    }

    public static function canLogVisitor(User $user, Visitor $visitor): bool
    {
        return self::runsOffice($user, $visitor->office_id);
    }
}
