<?php

namespace App\Support;

use App\Enums\PressReleaseStatus;
use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\PressRelease;
use App\Models\PrRequest;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Public Relations (PRU, in the Executive Chairman's office). PR officers (the "do" permission) and the head of
 * the unit take up requests from units, draft press releases, keep the publication calendar and record media
 * coverage; the head also plans campaigns with the officers. Press releases are approved by the Executive
 * Chairman, or by the head of PR when Settings say so (the head's own releases always go to the EC). Campaigns
 * are approved by the EC.
 *
 * Any officer can ask PR for something; they, and the heads of their department, follow the request. Issued
 * press releases can be read by all staff. Media coverage can be read by PR, the EC, EDs and Directors.
 */
final class PrAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.pr_department', 'PRU'))->first();
    }

    public static function head(): ?User
    {
        $id = self::department()?->head_user_id;

        return $id ? User::active()->find($id) : null;
    }

    public static function isHead(User $user): bool
    {
        $d = self::department();

        return $d !== null && $d->head_user_id === $user->id;
    }

    public static function isOfficer(User $user): bool
    {
        return self::isHead($user) || $user->can(Roles::DO_PR);
    }

    public static function seesAll(User $user): bool
    {
        return self::isOfficer($user) || $user->isEc() || $user->can(Roles::VIEW_PR);
    }

    /** @return Collection<int, User> the head and the PR officers */
    public static function officers(): Collection
    {
        $ids = User::active()->permission(Roles::DO_PR)->pluck('id')->merge(array_filter([self::department()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->orderBy('name')->get();
    }

    /** Who a press release drafted by $drafter goes to for approval. */
    public static function approverFor(User $drafter): ?User
    {
        $head = self::head();
        if (Setting::get('press_release_approver', 'ec') === 'head' && $head && $head->id !== $drafter->id) {
            return $head;
        }

        return HrAccess::chairman();
    }

    public static function canDecide(User $user, PressRelease $release): bool
    {
        return $release->status === PressReleaseStatus::Submitted && $release->approver_id === $user->id;
    }

    public static function canSeeRelease(User $user, PressRelease $release): bool
    {
        return in_array($release->status, [PressReleaseStatus::Issued, PressReleaseStatus::Withdrawn], true)
            || self::seesAll($user) || $release->approver_id === $user->id;
    }

    public static function seesCoverage(User $user): bool
    {
        return self::seesAll($user) || ($user->rank && $user->rank->level() <= Rank::Director->level());
    }

    // Requests

    public static function scopeRequests(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $units = HrAccess::directorateIds($user);

        return $query->where(fn ($q) => $q->where('requested_by', $user->id)->orWhereIn('directorate_id', $units ?: [0]));
    }

    public static function canSeeRequest(User $user, PrRequest $request): bool
    {
        return self::seesAll($user) || $request->requested_by === $user->id
            || ($request->directorate_id && in_array((int) $request->directorate_id, HrAccess::directorateIds($user), true));
    }
}
