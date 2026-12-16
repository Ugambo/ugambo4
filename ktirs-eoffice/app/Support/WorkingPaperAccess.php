<?php

namespace App\Support;

use App\Enums\AuditStatus;
use App\Enums\EngagementStatus;
use App\Models\AuditCase;
use App\Models\AuditEngagement;
use App\Models\User;
use App\Models\WorkingPaper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Who sees and works on working papers. They are the auditors' own evidence, so the audited side
 * does not see them. On an internal audit: Internal Audit, the EC and anyone with "view internal
 * audit" read them; the audit's team prepare them; the lead or an internal audit manager reviews.
 * On a tax audit case: whoever can see the case reads them; the team prepare them; the case lead
 * or a tax audit manager reviews. Nobody reviews their own paper.
 */
final class WorkingPaperAccess
{
    public static function canSee(User $user, Model $owner): bool
    {
        return match (true) {
            $owner instanceof AuditEngagement => InternalAuditAccess::seesAll($user),
            $owner instanceof AuditCase => TaxAuditAccess::canSeeCase($user, $owner),
            default => false,
        };
    }

    /** Adds papers: the audit's team (or a manager) while the audit is open. */
    public static function canWrite(User $user, Model $owner): bool
    {
        return match (true) {
            $owner instanceof AuditEngagement => ! in_array($owner->status, [EngagementStatus::Closed, EngagementStatus::Cancelled], true)
                && ($owner->isOnTeam($user) || InternalAuditAccess::isManager($user)),
            $owner instanceof AuditCase => TaxAuditAccess::canWorkOn($user, $owner),
            default => false,
        };
    }

    /** The preparer changes a draft or returned paper while the audit is open. */
    public static function canEdit(User $user, WorkingPaper $paper): bool
    {
        return $paper->status->isEditable() && $paper->prepared_by === $user->id && self::canWrite($user, $paper->workable);
    }

    public static function isReviewerOf(User $user, Model $owner): bool
    {
        return match (true) {
            $owner instanceof AuditEngagement => $owner->lead_id === $user->id || InternalAuditAccess::isManager($user),
            $owner instanceof AuditCase => $owner->lead_id === $user->id || TaxAuditAccess::isManager($user),
            default => false,
        };
    }

    /** Reviews a paper sent for review: the lead or a manager, never the preparer, while the audit is open. */
    public static function canReview(User $user, WorkingPaper $paper): bool
    {
        $owner = $paper->workable;

        return $paper->prepared_by !== $user->id && self::isReviewerOf($user, $owner) && self::isOpen($owner);
    }

    public static function isOpen(Model $owner): bool
    {
        return match (true) {
            $owner instanceof AuditEngagement => ! in_array($owner->status, [EngagementStatus::Closed, EngagementStatus::Cancelled], true),
            $owner instanceof AuditCase => $owner->status !== AuditStatus::Closed,
            default => false,
        };
    }

    /** Who is told a paper waits for review. @return Collection<int, User> */
    public static function reviewers(Model $owner): Collection
    {
        $managers = $owner instanceof AuditEngagement ? InternalAuditAccess::managers()
            : User::active()->permission(Roles::MANAGE_TAX_AUDIT)->get()->merge(User::active()->whereKey(TaxAuditAccess::department()?->head_user_id ?? 0)->get());

        return $managers->push($owner->lead)->filter()->unique('id')->values();
    }
}
