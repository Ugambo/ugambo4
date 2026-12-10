<?php

namespace App\Support;

use App\Enums\PurchaseRequestStatus;
use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\FixedAsset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who does what in procurement. Any member of staff raises a purchase request for their unit and sees
 * their own. The head of their unit recommends it; it is approved by amount: up to the Director's
 * limit by the Director of the department asking, up to the ED's limit by the ED over it, above that
 * by the EC (a Director never approves their own request, and a department under the EC's office goes
 * from its Director straight to the EC). Procurement officers (the "do" permission) check needs,
 * record quotations, issue orders and keep the suppliers and fixed-asset registers; managers (the EC,
 * the Director of Administration & General Services, the head of the Procurement unit, the manager
 * role) also award, suspend or blacklist suppliers, cancel orders and approve the disposal of assets.
 * Storekeepers receive goods into their store. Heads of department and of units, and the ED over a
 * department, read its requests and orders and its assets; a custodian sees the assets in their care.
 * Auditors and the ED over Administration read everything.
 */
final class ProcurementAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.procurement_department', 'AGSD'))->first();
    }

    public static function unit(): ?Department
    {
        return Department::where('abbreviation', (string) config('eoffice.procurement_unit', 'AGSD-PRC'))->first();
    }

    public static function isManager(User $user): bool
    {
        return $user->isEc() || $user->can(Roles::MANAGE_PROCUREMENT)
            || (($d = self::department()) && $d->head_user_id === $user->id)
            || (($u = self::unit()) && $u->head_user_id === $user->id);
    }

    public static function isOfficer(User $user): bool
    {
        return self::isManager($user) || $user->can(Roles::DO_PROCUREMENT);
    }

    public static function seesAll(User $user): bool
    {
        return self::isOfficer($user) || $user->can(Roles::VIEW_PROCUREMENT) || (($d = self::department()) && $d->supervising_ed_id === $user->id);
    }

    /** @return Collection<int, User> */
    public static function officers(): Collection
    {
        $ids = User::active()->permission([Roles::DO_PROCUREMENT, Roles::MANAGE_PROCUREMENT])->pluck('id')
            ->merge(array_filter([self::department()?->head_user_id, self::unit()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->get();
    }

    /** @return Collection<int, User> */
    public static function managers(): Collection
    {
        $ids = User::active()->permission(Roles::MANAGE_PROCUREMENT)->pluck('id')
            ->merge(array_filter([self::department()?->head_user_id, self::unit()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->get();
    }

    /** Departments $user heads, or supervises as ED. @return int[] */
    public static function directorateIds(User $user): array
    {
        return Directorate::where('head_user_id', $user->id)->orWhere('supervising_ed_id', $user->id)->pluck('id')->all();
    }

    /** Units $user heads, with the units and desks under them. @return int[] */
    public static function unitIds(User $user): array
    {
        $units = Department::where('head_user_id', $user->id)->pluck('id');

        return $units->isEmpty() ? [] : $units->merge(Department::whereIn('parent_id', $units)->pluck('id'))->unique()->values()->all();
    }

    public static function chairman(): ?User
    {
        return User::active()->where('rank', Rank::ExecutiveChairman->value)->orderBy('id')->first();
    }

    // Who decides

    /** The head of the requester's unit (or of the office above a desk); null when they head it themselves or have no unit. */
    public static function recommenderFor(User $requester): ?User
    {
        if ($requester->rankLevel() <= Rank::Director->level()) {
            return null;
        }
        $unit = $requester->department;
        $seen = 0;
        while ($unit && $seen++ < 5) {
            if ($unit->head_user_id && $unit->head_user_id !== $requester->id && ($head = User::active()->find($unit->head_user_id))) {
                return $head;
            }
            $unit = $unit->parent_id ? Department::find($unit->parent_id) : null;
        }

        return null;
    }

    /** The level that approves $amount: director, ed or ec. */
    public static function levelFor(float $amount): string
    {
        return match (true) {
            $amount <= (float) Setting::get('procurement_director_limit', 250000) => 'director',
            $amount <= (float) Setting::get('procurement_ed_limit', 2000000) => 'ed',
            default => 'ec',
        };
    }

    /**
     * Who approves a request of $amount from $directorate raised by $requester: [level, user]. Nobody approves their own,
     * so the request goes up a level; a department with no ED over it goes from its Director to the EC.
     *
     * @return array{0: string, 1: ?User}
     */
    public static function approverFor(Directorate $directorate, float $amount, User $requester): array
    {
        $levels = ['director', 'ed', 'ec'];
        $start = array_search(self::levelFor($amount), $levels, true);
        foreach (array_slice($levels, $start) as $level) {
            $id = match ($level) {
                'director' => $directorate->head_user_id,
                'ed' => $directorate->supervising_ed_id,
                'ec' => self::chairman()?->id,
            };
            if ($id && ($level === 'ec' || $id !== $requester->id) && ($user = User::active()->find($id))) {
                return [$level, $user];
            }
        }

        return ['ec', self::chairman()];
    }

    public static function canRecommend(User $user, PurchaseRequest $pr): bool
    {
        return $pr->status === PurchaseRequestStatus::Recommendation && $pr->requested_by !== $user->id
            && ($pr->recommender_id === $user->id || ($pr->recommender && $user->canActFor($pr->recommender))
                || in_array($pr->directorate_id, Directorate::where('head_user_id', $user->id)->pluck('id')->all(), true));
    }

    /** The approver (or someone acting for them), or the EC; at approval or, for an award above the approved sum, at award review. */
    public static function canApprove(User $user, PurchaseRequest $pr): bool
    {
        if (! in_array($pr->status, [PurchaseRequestStatus::Approval, PurchaseRequestStatus::AwardReview], true) || $pr->requested_by === $user->id) {
            return false;
        }

        return $user->isEc() || $pr->approver_id === $user->id || ($pr->approver && $user->canActFor($pr->approver));
    }

    /** The head of the requesting department or unit certifies a service or works done (or the requester, when they head it). */
    public static function canCertify(User $user, PurchaseOrder $order): bool
    {
        $pr = $order->request;

        return in_array($pr->directorate_id, Directorate::where('head_user_id', $user->id)->pluck('id')->all(), true)
            || ($pr->department_id && in_array($pr->department_id, self::unitIds($user), true))
            || $pr->recommender_id === $user->id;
    }

    /** Requests waiting for $user's own decision. */
    public static function awaiting(User $user): Builder
    {
        $principals = array_merge([$user->id], $user->currentPrincipals()->pluck('id')->all());

        return PurchaseRequest::query()->where('requested_by', '!=', $user->id)->where(function ($q) use ($principals, $user) {
            $q->where(fn ($w) => $w->where('status', PurchaseRequestStatus::Recommendation->value)->whereIn('recommender_id', $principals))
                ->orWhere(fn ($w) => $w->whereIn('status', [PurchaseRequestStatus::Approval->value, PurchaseRequestStatus::AwardReview->value])
                    ->whereIn('approver_id', $principals));
            if ($user->isEc()) {
                $q->orWhere(fn ($w) => $w->whereIn('status', [PurchaseRequestStatus::Approval->value, PurchaseRequestStatus::AwardReview->value])
                    ->where('approval_level', 'ec'));
            }
        });
    }

    // What each person sees

    public static function scopeRequests(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('requested_by', $user->id)->orWhere('recommender_id', $user->id)->orWhere('approver_id', $user->id)
            ->orWhereIn('directorate_id', self::directorateIds($user) ?: [0])
            ->orWhereIn('department_id', self::unitIds($user) ?: [0]));
    }

    public static function canSeeRequest(User $user, PurchaseRequest $pr): bool
    {
        return self::seesAll($user) || $pr->requested_by === $user->id || $pr->recommender_id === $user->id || $pr->approver_id === $user->id
            || ($pr->approver && $user->canActFor($pr->approver)) || ($pr->recommender && $user->canActFor($pr->recommender))
            || in_array($pr->directorate_id, self::directorateIds($user), true)
            || ($pr->department_id && in_array($pr->department_id, self::unitIds($user), true))
            || ($user->isEc() && $pr->approval_level === 'ec');
    }

    /** Storekeepers see orders for goods, to receive them. */
    public static function receivesGoods(User $user): bool
    {
        return $user->can(Roles::MANAGE_STORES);
    }

    public static function scopeOrders(Builder $query, User $user): Builder
    {
        if (self::seesAll($user) || self::receivesGoods($user)) {
            return $query;
        }

        return $query->whereHas('request', fn ($q) => self::scopeRequests($q, $user));
    }

    public static function canSeeOrder(User $user, PurchaseOrder $order): bool
    {
        return self::seesAll($user) || self::receivesGoods($user) || self::canSeeRequest($user, $order->request);
    }

    public static function scopeAssets(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('custodian_id', $user->id)
            ->orWhereIn('directorate_id', self::directorateIds($user) ?: [0])
            ->orWhereIn('department_id', self::unitIds($user) ?: [0]));
    }

    public static function canSeeAsset(User $user, FixedAsset $asset): bool
    {
        return self::seesAll($user) || $asset->custodian_id === $user->id
            || ($asset->directorate_id && in_array($asset->directorate_id, self::directorateIds($user), true))
            || ($asset->department_id && in_array($asset->department_id, self::unitIds($user), true));
    }

    /** Sees the assets menu: the register keepers, auditors, and anyone with assets in their care or under them. */
    public static function seesAssets(User $user): bool
    {
        return self::seesAll($user) || self::directorateIds($user) !== [] || self::unitIds($user) !== []
            || FixedAsset::where('custodian_id', $user->id)->exists();
    }
}
