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
 * register: the principal and their P.A.s. The Executive Chairman can look at the EDs' diaries but
 * not change them. Staff invited to an engagement see it; anyone may ask an office for an appointment.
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

    public static function canView(User $user, ?int $officeId): bool
    {
        return self::runsOffice($user, $officeId) || ($officeId !== null && $user->isEc());
    }

    /** @return Collection<int, User> the offices this person can open the diary of, the EC's first */
    public static function viewableOffices(User $user): Collection
    {
        $ids = $user->isEc() ? self::principals()->pluck('id')->all() : self::offices($user);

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
        return self::runsOffice($user, $entry->office_id);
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
