<?php

namespace App\Services\InternalAudit;

use App\Enums\EngagementStatus;
use App\Enums\RiskCategory;
use App\Enums\RiskLevel;
use App\Enums\RiskStatus;
use App\Models\AuditEngagement;
use App\Models\AuditRisk;
use App\Models\Directorate;
use App\Models\Setting;
use App\Models\User;
use App\Support\InternalAuditAccess;
use App\Support\ReferenceNumber;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Internal Audit's risk register. Internal auditors record a department's risks, rate how likely
 * and how serious each is (1 to 5; the score is the product), note the controls in place and the
 * mitigation agreed, and review each risk on a cycle set by its level. The risk's owner (usually
 * the head of the department) reports what is being done; a manager closes a risk that no longer
 * applies. Audits can be linked to the risks they cover, and findings to the risk they bear on.
 */
class RiskService
{
    use Concerns;

    /** @param array<string, mixed> $data */
    public function save(?AuditRisk $risk, array $data, User $by): AuditRisk
    {
        $this->mustAudit($by);
        if ($risk?->status === RiskStatus::Closed) {
            throw ValidationException::withMessages(['title' => 'A closed risk is not changed. Reopen it first.']);
        }
        $unit = Directorate::with('head')->findOrFail((int) $data['directorate_id']);
        $ownerId = ! empty($data['owner_id']) ? (int) $data['owner_id'] : $unit->head_user_id;
        if ($ownerId && ! User::active()->whereKey($ownerId)->exists()) {
            throw ValidationException::withMessages(['owner_id' => 'Choose an active officer as the owner.']);
        }
        $fields = [
            'title' => $data['title'], 'description' => $data['description'], 'category' => RiskCategory::from($data['category']),
            'directorate_id' => $unit->id, 'owner_id' => $ownerId, 'controls' => $data['controls'] ?? null, 'control_rating' => $data['control_rating'] ?? null,
            'mitigation' => $data['mitigation'] ?? null, 'target_on' => $data['target_on'] ?? null,
        ];
        [$l, $i] = $this->ratings($data['likelihood'], $data['impact']);
        [$rl, $ri] = $this->residual($data['residual_likelihood'] ?? null, $data['residual_impact'] ?? null);

        if (! $risk) {
            $risk = DB::transaction(function () use ($fields, $l, $i, $rl, $ri, $by) {
                $risk = AuditRisk::create($fields + [
                    'number' => ReferenceNumber::internalAudit('RSK'), 'likelihood' => $l, 'impact' => $i, 'score' => $l * $i,
                    'residual_likelihood' => $rl, 'residual_impact' => $ri, 'status' => RiskStatus::Open,
                    'review_on' => self::nextReview(RiskLevel::fromScore($l * $i))->toDateString(), 'last_reviewed_at' => now(), 'created_by' => $by->id,
                ]);
                $risk->events()->create(['user_id' => $by->id, 'kind' => 'created', 'likelihood' => $l, 'impact' => $i,
                    'body' => 'Recorded: likelihood '.$l.', impact '.$i.' (score '.($l * $i).', '.mb_strtolower($risk->level()->label()).'). Next review by '.$risk->review_on->format('j M Y').'.']);

                return $risk;
            });
            $this->log($risk, $by, 'risk_recorded', 'Recorded risk '.$risk->number.' for '.$unit->name.': '.$risk->title);
            $this->tell(array_filter([$risk->owner, $unit->head]), $by, 'Risk recorded for '.$unit->name.': '.$risk->title,
                $risk->level()->label().' risk (score '.$risk->score.'). Internal Audit has recorded it in the risk register. Report what is being done about it on the risk\'s page.',
                'internal-audit.risks.show', [$risk->id], $risk->number);

            return $risk;
        }

        $ratingChanged = $risk->likelihood !== $l || $risk->impact !== $i;
        DB::transaction(function () use ($risk, $fields, $l, $i, $rl, $ri, $by, $ratingChanged) {
            $risk->fill($fields + ['likelihood' => $l, 'impact' => $i, 'score' => $l * $i, 'residual_likelihood' => $rl, 'residual_impact' => $ri]);
            $changed = array_keys($risk->getDirty());
            $risk->save();
            if ($changed) {
                $risk->events()->create(['user_id' => $by->id, 'kind' => 'change', 'likelihood' => $ratingChanged ? $l : null, 'impact' => $ratingChanged ? $i : null,
                    'body' => 'Changed'.($ratingChanged ? ': now likelihood '.$l.', impact '.$i.' (score '.($l * $i).')' : '').'.']);
            }
        });
        $this->log($risk, $by, 'risk_changed', 'Changed risk '.$risk->number);

        return $risk;
    }

    /** A periodic review: the ratings now, the residual ratings once controls work, and what Audit found. */
    public function review(AuditRisk $risk, array $data, User $by): void
    {
        $this->mustAudit($by);
        if ($risk->status === RiskStatus::Closed) {
            throw ValidationException::withMessages(['note' => 'A closed risk is not reviewed. Reopen it first.']);
        }
        [$l, $i] = $this->ratings($data['likelihood'], $data['impact']);
        [$rl, $ri] = $this->residual($data['residual_likelihood'] ?? null, $data['residual_impact'] ?? null);
        $was = $risk->score;
        DB::transaction(function () use ($risk, $l, $i, $rl, $ri, $data, $by, $was) {
            $next = self::nextReview(RiskLevel::fromScore($l * $i));
            $risk->forceFill(['likelihood' => $l, 'impact' => $i, 'score' => $l * $i, 'residual_likelihood' => $rl, 'residual_impact' => $ri,
                'control_rating' => $data['control_rating'] ?? $risk->control_rating, 'last_reviewed_at' => now(), 'review_on' => $next->toDateString()])->save();
            $trend = $l * $i === $was ? 'unchanged' : ($l * $i > $was ? 'up from '.$was : 'down from '.$was);
            $risk->events()->create(['user_id' => $by->id, 'kind' => 'review', 'likelihood' => $l, 'impact' => $i,
                'body' => 'Reviewed: score '.($l * $i).' ('.$trend.'). '.$data['note'].' Next review by '.$next->format('j M Y').'.']);
        });
        $this->log($risk, $by, 'risk_reviewed', 'Reviewed risk '.$risk->number);
        if ($risk->score > $was) {
            $this->tell(array_filter([$risk->owner, $risk->directorate?->head]), $by, 'Risk has risen: '.$risk->title,
                'Internal Audit reviewed the risk and now rates it '.mb_strtolower($risk->level()->label()).' (score '.$risk->score.', was '.$was.'). '.$data['note'],
                'internal-audit.risks.show', [$risk->id], $risk->number);
        }
    }

    /** The owner or the head of the department reports what is being done; the first report marks the risk as being treated. */
    public function progress(AuditRisk $risk, string $body, User $by): void
    {
        if (! InternalAuditAccess::canUpdateRisk($by, $risk)) {
            throw new AuthorizationException('The risk\'s owner, or the head of the department, reports on it.');
        }
        if ($risk->status === RiskStatus::Closed) {
            throw ValidationException::withMessages(['body' => 'This risk is closed.']);
        }
        DB::transaction(function () use ($risk, $body, $by) {
            if ($risk->status === RiskStatus::Open) {
                $risk->forceFill(['status' => RiskStatus::Treating])->save();
            }
            $risk->events()->create(['user_id' => $by->id, 'kind' => 'update', 'body' => $body]);
        });
        $this->log($risk, $by, 'risk_update', 'Reported on risk '.$risk->number);
        $this->tell(InternalAuditAccess::managers()->push($risk->creator), $by, 'Update on risk '.$risk->number.': '.$risk->title,
            $by->name.': '.$body, 'internal-audit.risks.show', [$risk->id], $risk->number);
    }

    public function close(AuditRisk $risk, string $note, User $by): void
    {
        $this->mustManage($by);
        if ($risk->status === RiskStatus::Closed) {
            throw ValidationException::withMessages(['closing_note' => 'This risk is already closed.']);
        }
        $risk->forceFill(['status' => RiskStatus::Closed, 'closing_note' => $note, 'closed_at' => now()])->save();
        $risk->events()->create(['user_id' => $by->id, 'kind' => 'status', 'body' => 'Closed: '.$note]);
        $this->log($risk, $by, 'risk_closed', 'Closed risk '.$risk->number);
        $this->tell(array_filter([$risk->owner, $risk->directorate?->head]), $by, 'Risk closed: '.$risk->title, $note, 'internal-audit.risks.show', [$risk->id], $risk->number);
    }

    public function reopen(AuditRisk $risk, string $note, User $by): void
    {
        $this->mustManage($by);
        if ($risk->status !== RiskStatus::Closed) {
            throw ValidationException::withMessages(['note' => 'Only a closed risk is reopened.']);
        }
        $risk->forceFill(['status' => RiskStatus::Open, 'closing_note' => null, 'closed_at' => null, 'review_on' => today()->toDateString()])->save();
        $risk->events()->create(['user_id' => $by->id, 'kind' => 'status', 'body' => 'Reopened: '.$note.' Review due now.']);
        $this->log($risk, $by, 'risk_reopened', 'Reopened risk '.$risk->number);
    }

    /** The risks an audit covers: chosen by its lead or a manager, from the register (usually the unit's own). @param int[] $riskIds */
    public function linkToEngagement(AuditEngagement $engagement, array $riskIds, User $by): void
    {
        if (! InternalAuditAccess::isManager($by) && $engagement->lead_id !== $by->id) {
            throw new AuthorizationException('The audit\'s lead (or an internal audit manager) chooses the risks it covers.');
        }
        if (in_array($engagement->status, [EngagementStatus::Closed, EngagementStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['risk_ids' => 'This audit is finished.']);
        }
        $ids = AuditRisk::whereIn('id', array_map('intval', $riskIds))->pluck('id')->all();
        $engagement->risks()->sync($ids);
        $this->event($engagement, $by, $ids ? 'Risks covered: '.AuditRisk::whereIn('id', $ids)->pluck('number')->join(', ').'.' : 'No risks from the register linked.', 'note');
        $this->log($engagement, $by, 'audit_risks', 'Linked '.count($ids).' risk(s) to '.$engagement->number);
    }

    /** When the next review falls due for a risk of this level. */
    public static function nextReview(RiskLevel $level, ?CarbonImmutable $from = null): CarbonImmutable
    {
        $months = in_array($level, [RiskLevel::High, RiskLevel::Critical], true)
            ? (int) Setting::get('ia_risk_review_months_high', 3) : (int) Setting::get('ia_risk_review_months', 6);

        return ($from ?? CarbonImmutable::today())->addMonthsNoOverflow(max(1, $months));
    }

    /** @return array{int, int} */
    private function ratings(mixed $likelihood, mixed $impact): array
    {
        $l = (int) $likelihood;
        $i = (int) $impact;
        if ($l < 1 || $l > 5 || $i < 1 || $i > 5) {
            throw ValidationException::withMessages(['likelihood' => 'Rate likelihood and impact from 1 to 5.']);
        }

        return [$l, $i];
    }

    /** @return array{?int, ?int} */
    private function residual(mixed $likelihood, mixed $impact): array
    {
        $l = $likelihood !== null && $likelihood !== '' ? (int) $likelihood : null;
        $i = $impact !== null && $impact !== '' ? (int) $impact : null;
        if (($l === null) !== ($i === null)) {
            throw ValidationException::withMessages(['residual_likelihood' => 'Give both the residual likelihood and impact, or neither.']);
        }
        if ($l !== null && ($l < 1 || $l > 5 || $i < 1 || $i > 5)) {
            throw ValidationException::withMessages(['residual_likelihood' => 'Rate the residual risk from 1 to 5.']);
        }

        return [$l, $i];
    }

    private function mustAudit(User $by): void
    {
        if (! InternalAuditAccess::isAuditor($by)) {
            throw new AuthorizationException('Internal Audit keeps the risk register.');
        }
    }

    private function mustManage(User $by): void
    {
        if (! InternalAuditAccess::isManager($by)) {
            throw new AuthorizationException('The head of Internal Audit (or an internal audit manager) does this.');
        }
    }
}
