<?php

namespace App\Support;

use App\Enums\Rank;
use App\Enums\TravelStatus;
use App\Models\Directorate;
use App\Models\Setting;
use App\Models\TravelRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who works on travel. Anyone may ask to travel on duty, and a P.A. may ask for their principal. The
 * head of the traveller's unit recommends (staff below Director); the ED over the directorate approves,
 * or the EC when the traveller is an ED, the trip is abroad, or the estimate reaches the EC threshold.
 * The EC's own travel needs no approval. Finance & Accounts (manage finance) pays the advance and
 * accepts the retirement; auditors (view finance) and the EC read everything. Directors and EDs read
 * their directorates' travel.
 */
final class TravelAccess
{
    public static function isFinance(User $user): bool
    {
        return $user->can(Roles::MANAGE_FINANCE);
    }

    /**
     * Who sets the travel figures (rates per night, day trip shares by kilometres, reasons): the Director of
     * Administration & General Services and the heads of its units, and Super Admins. Everyone else reads them.
     */
    public static function canSetRates(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }
        $ags = Directorate::where('abbreviation', (string) config('eoffice.travel_rates_directorate', 'AGSD'))->value('id');

        return $ags !== null && (int) $user->directorate_id === (int) $ags
            && in_array($user->rank, [Rank::Director, Rank::HeadOfDepartment], true);
    }

    public static function seesAll(User $user): bool
    {
        return $user->isEc() || $user->can(Roles::MANAGE_FINANCE) || $user->can(Roles::VIEW_FINANCE);
    }

    /** Directorates $user heads or supervises. @return int[] */
    public static function directorateIds(User $user): array
    {
        return Directorate::where('head_user_id', $user->id)->orWhere('supervising_ed_id', $user->id)->pluck('id')->all();
    }

    /** May ask on behalf of: themselves, and the principal they are P.A. to. @return Collection<int, User> */
    public static function travellersFor(User $user): Collection
    {
        return collect([$user])->when($user->isPa() && $user->paTo?->is_active, fn ($c) => $c->push($user->paTo))->values();
    }

    /** The head of the traveller's unit (staff below Director only); null when there is none. */
    public static function recommenderFor(User $traveller): ?User
    {
        return $traveller->isPa() ? null : TransportAccess::approverFor($traveller);
    }

    /** Who approves: nobody for the EC; the EC for EDs, travel abroad and large estimates; otherwise the ED over the directorate. */
    public static function approverFor(User $traveller, string $scope, float $estimate): ?User
    {
        if ($traveller->isEc()) {
            return null;
        }
        if ($traveller->isEd() || $scope === 'abroad' || $estimate >= (float) Setting::get('travel_ec_threshold', 1000000)) {
            return Office::ec();
        }
        $directorateId = $traveller->isPa() ? ($traveller->paTo?->directorate_id ?? $traveller->directorate_id) : $traveller->directorate_id;
        $approver = Office::principalForDirectorate($directorateId);

        return $approver?->is($traveller) ? Office::ec() : $approver;
    }

    private static function standsFor(User $user, ?User $principal): bool
    {
        return $principal !== null && $user->canActFor($principal);
    }

    public static function canRecommend(User $user, TravelRequest $t): bool
    {
        return $t->status === TravelStatus::Recommendation && $user->id !== $t->traveller_id
            && (self::standsFor($user, $t->recommender) || in_array($t->directorate_id, Directorate::where('head_user_id', $user->id)->pluck('id')->all(), true));
    }

    public static function canApprove(User $user, TravelRequest $t): bool
    {
        return $t->status === TravelStatus::Approval && $user->id !== $t->traveller_id
            && (self::standsFor($user, $t->approver) || ($user->isEc() && ! $t->traveller?->isEc()));
    }

    public static function canPayAdvance(User $user, TravelRequest $t): bool
    {
        return self::isFinance($user) && $t->waitingForAdvance() && $user->id !== $t->traveller_id;
    }

    /** The traveller (or whoever asked for them) sends the report and retirement once the trip has begun. */
    public static function canRetire(User $user, TravelRequest $t): bool
    {
        return in_array($t->status, [TravelStatus::Approved, TravelStatus::Advanced], true) && ! $t->departs_on->isFuture()
            && in_array($user->id, [$t->traveller_id, $t->created_by], true)
            && ($t->status === TravelStatus::Advanced || ! $t->hasAdvance());
    }

    public static function canSettle(User $user, TravelRequest $t): bool
    {
        return self::isFinance($user) && $t->status === TravelStatus::Retiring && $user->id !== $t->traveller_id;
    }

    /** Withdrawn by the traveller or whoever asked, until an advance is paid or the trip begins. */
    public static function canCancel(User $user, TravelRequest $t): bool
    {
        return in_array($user->id, [$t->traveller_id, $t->created_by], true)
            && ($t->status->pending() || ($t->status === TravelStatus::Approved && $t->departs_on->isFuture()));
    }

    public static function canSee(User $user, TravelRequest $t): bool
    {
        return self::seesAll($user) || self::canRecommend($user, $t) || self::canApprove($user, $t)
            || in_array($user->id, array_filter([$t->traveller_id, $t->created_by, $t->recommender_id, $t->approver_id, $t->approved_by]), true)
            || ($user->pa_to_id !== null && $user->pa_to_id === $t->traveller_id)
            || in_array($t->directorate_id, self::directorateIds($user), true);
    }

    /** Travel $user may read. */
    public static function scope(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $dirs = self::directorateIds($user);

        return $query->where(function ($q) use ($user, $dirs) {
            $q->whereIn('traveller_id', array_filter([$user->id, $user->pa_to_id]))->orWhere('created_by', $user->id)
                ->orWhere('recommender_id', $user->id)->orWhere('approver_id', $user->id)->orWhere('approved_by', $user->id);
            if ($dirs) {
                $q->orWhereIn('directorate_id', $dirs);
            }
        });
    }

    /** Requests waiting for $user to recommend or approve. */
    public static function awaiting(Builder $query, User $user): Builder
    {
        $ids = $user->currentPrincipals()->pluck('id')->push($user->id)->all();
        $headed = Directorate::where('head_user_id', $user->id)->pluck('id')->all();

        return $query->where('traveller_id', '!=', $user->id)->where(function ($q) use ($ids, $headed) {
            $q->where(fn ($w) => $w->where('status', TravelStatus::Recommendation->value)
                ->where(fn ($x) => $x->whereIn('recommender_id', $ids)->when($headed, fn ($y) => $y->orWhereIn('directorate_id', $headed))))
                ->orWhere(fn ($w) => $w->where('status', TravelStatus::Approval->value)->whereIn('approver_id', $ids));
        });
    }

    /** Finance & Accounts staff to tell of advances to pay and retirements to check. @return Collection<int, User> */
    public static function finance(): Collection
    {
        return User::active()->permission(Roles::MANAGE_FINANCE)->get()->reject(fn (User $u) => $u->isEc())->sortBy('name')->values();
    }
}
