<?php

namespace App\Services\InternalAudit;

use App\Enums\EngagementStatus;
use App\Enums\FindingRisk;
use App\Enums\FindingStatus;
use App\Models\AuditEngagement;
use App\Models\AuditQuery;
use App\Models\Directorate;
use App\Models\InternalAuditFinding;
use App\Models\Setting;
use App\Models\User;
use App\Support\Attachments;
use App\Support\InternalAuditAccess;
use App\Support\ReferenceNumber;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Audit findings and their follow-up. Internal Audit records a finding (from an audit or a query)
 * with its risk and recommendation; the head of the department gives management's response and
 * the action agreed, who carries it out and by when; the owner (or the head) reports it done, with
 * evidence; Internal Audit verifies and closes it, or sends it back. A manager may close a finding
 * as a risk management has accepted, recording who accepted it.
 */
class FindingService
{
    use Concerns;

    /** @param array{directorate_id: int, title: string, observation: string, risk: string, recommendation: string, amount_involved?: mixed, audit_engagement_id?: ?int, audit_query_id?: ?int} $data */
    public function record(array $data, User $by, ?array $files = null): InternalAuditFinding
    {
        $this->mustAudit($by);
        $engagement = ! empty($data['audit_engagement_id']) ? AuditEngagement::find($data['audit_engagement_id']) : null;
        $query = ! empty($data['audit_query_id']) ? AuditQuery::find($data['audit_query_id']) : null;
        $unitId = (int) ($engagement?->directorate_id ?? $query?->directorate_id ?? $data['directorate_id']);
        if ($engagement && ! in_array($engagement->status, [EngagementStatus::Fieldwork, EngagementStatus::Reported], true)) {
            throw ValidationException::withMessages(['audit_engagement_id' => 'Findings are recorded on an audit once fieldwork has started.']);
        }
        $unit = Directorate::findOrFail($unitId);
        $finding = DB::transaction(function () use ($data, $by, $files, $engagement, $query, $unit) {
            $finding = InternalAuditFinding::create([
                'number' => ReferenceNumber::internalAudit('FND'), 'audit_engagement_id' => $engagement?->id ?? $query?->audit_engagement_id, 'audit_query_id' => $query?->id,
                'audit_risk_id' => ! empty($data['audit_risk_id']) ? (int) $data['audit_risk_id'] : null,
                'directorate_id' => $unit->id, 'title' => $data['title'], 'observation' => $data['observation'], 'risk' => FindingRisk::from($data['risk']),
                'recommendation' => $data['recommendation'], 'amount_involved' => ($data['amount_involved'] ?? null) !== null && $data['amount_involved'] !== '' ? $data['amount_involved'] : null,
                'status' => FindingStatus::Open, 'response_due_on' => self::responseDue(now()), 'created_by' => $by->id,
            ]);
            Attachments::storeMany($files, $finding, $by, 'finding');
            $this->event($finding, $by, 'Finding recorded ('.mb_strtolower($finding->risk->label()).' risk). Response due by '.$finding->response_due_on->format('j M Y').'.');

            return $finding;
        });
        $this->log($finding, $by, 'finding_recorded', 'Recorded finding '.$finding->number.' on '.$unit->name.': '.$finding->title);
        $to = [$unit->head];
        if ($finding->risk === FindingRisk::High && $unit->supervising_ed_id) {
            $to[] = User::find($unit->supervising_ed_id);
        }
        $this->tell($to, $by, 'Audit finding for your response: '.$finding->title,
            $finding->risk->label().' risk. Give management\'s response and the action agreed by '.$finding->response_due_on->format('l j M Y').'.',
            'internal-audit.findings.show', [$finding->id], $finding->number);

        return $finding;
    }

    public static function responseDue(\DateTimeInterface $from): CarbonImmutable
    {
        return CarbonImmutable::parse(WorkingDays::add(CarbonImmutable::parse($from)->startOfDay(), (int) Setting::get('internal_audit_response_days', 10)));
    }

    /** Management's response: the action agreed, who carries it out and by when. Given again to revise the plan. */
    public function respond(InternalAuditFinding $finding, array $data, User $by): void
    {
        if (! InternalAuditAccess::canRespond($by, $finding)) {
            throw new AuthorizationException('The head of the department gives management\'s response.');
        }
        if (! in_array($finding->status, [FindingStatus::Open, FindingStatus::Responded], true)) {
            throw ValidationException::withMessages(['management_response' => 'This finding is not waiting for a response.']);
        }
        $owner = User::find($data['owner_id']);
        $target = CarbonImmutable::parse($data['target_on']);
        if (! $owner?->is_active) {
            throw ValidationException::withMessages(['owner_id' => 'Choose who will carry out the action.']);
        }
        if ($target->lt(today())) {
            throw ValidationException::withMessages(['target_on' => 'The target date cannot be in the past.']);
        }
        $revised = $finding->status === FindingStatus::Responded;
        $finding->forceFill(['status' => FindingStatus::Responded, 'management_response' => $data['management_response'], 'agreed_action' => $data['agreed_action'],
            'owner_id' => $owner->id, 'target_on' => $target, 'responded_at' => $finding->responded_at ?? now()])->save();
        $this->event($finding, $by, ($revised ? 'Action plan revised' : 'Management responded').': '.$data['agreed_action'].' By '.$owner->name.', by '.$target->format('j M Y').'.');
        $this->log($finding, $by, 'finding_responded', 'Responded to finding '.$finding->number);
        $this->tell(collect([$finding->creator, $owner])->merge(InternalAuditAccess::managers()), $by, 'Management response to finding '.$finding->number,
            Str::limit($data['agreed_action'], 200).' '.$owner->name.', by '.$target->format('j M Y').'.', 'internal-audit.findings.show', [$finding->id], $finding->number);
    }

    public function reportDone(InternalAuditFinding $finding, string $note, ?array $files, User $by): void
    {
        if (! InternalAuditAccess::canReportDone($by, $finding)) {
            throw new AuthorizationException('The officer who owns the action, or the head of the department, reports it done.');
        }
        if ($finding->status !== FindingStatus::Responded) {
            throw ValidationException::withMessages(['note' => 'Only an agreed action is reported done.']);
        }
        DB::transaction(function () use ($finding, $note, $files, $by) {
            $finding->forceFill(['status' => FindingStatus::Implemented, 'implemented_at' => now()])->save();
            Attachments::storeMany($files, $finding, $by, 'evidence');
            $this->event($finding, $by, 'Reported done: '.$note.($files ? ' ('.count($files).' paper(s) as evidence)' : ''));
        });
        $this->tell(collect([$finding->creator])->merge(InternalAuditAccess::managers()), $by, 'Audit finding reported done: '.$finding->number,
            $by->name.': '.Str::limit($note, 200), 'internal-audit.findings.show', [$finding->id], $finding->number);
    }

    /** Internal Audit checks what was done: closes the finding, or sends it back as not yet done. */
    public function verify(InternalAuditFinding $finding, bool $done, string $note, User $by): void
    {
        $this->mustAudit($by);
        if ($finding->status !== FindingStatus::Implemented) {
            throw ValidationException::withMessages(['note' => 'Only a finding reported done is verified.']);
        }
        $finding->forceFill($done ? ['status' => FindingStatus::Closed, 'closed_at' => now(), 'closed_by' => $by->id]
            : ['status' => FindingStatus::Responded, 'implemented_at' => null])->save();
        $this->event($finding, $by, ($done ? 'Verified and closed' : 'Not yet done; sent back').': '.$note);
        $this->log($finding, $by, $done ? 'finding_closed' : 'finding_sent_back', ($done ? 'Closed' : 'Sent back').' finding '.$finding->number);
        $this->tell([$finding->owner, $finding->directorate->head], $by, $done ? 'Audit finding closed: '.$finding->number : 'Audit finding not yet resolved: '.$finding->number,
            $note, 'internal-audit.findings.show', [$finding->id], $finding->number);
    }

    /** Management chose to live with the risk (e.g. on the EC's minute): closed without the action. */
    public function acceptRisk(InternalAuditFinding $finding, string $note, User $by): void
    {
        if (! InternalAuditAccess::isManager($by)) {
            throw new AuthorizationException('The head of Internal Audit records a risk management accepted.');
        }
        if (! $finding->status->isOpen()) {
            throw ValidationException::withMessages(['note' => 'This finding is already closed.']);
        }
        $finding->forceFill(['status' => FindingStatus::RiskAccepted, 'closed_at' => now(), 'closed_by' => $by->id])->save();
        $this->event($finding, $by, 'Closed as a risk management accepted: '.$note);
        $this->log($finding, $by, 'finding_risk_accepted', 'Recorded risk accepted on finding '.$finding->number);
        $this->tell([$finding->owner, $finding->directorate->head], $by, 'Audit finding closed: risk accepted', $note,
            'internal-audit.findings.show', [$finding->id], $finding->number);
    }

    public function comment(InternalAuditFinding $finding, string $body, User $by): void
    {
        $audit = InternalAuditAccess::isAuditor($by);
        if (! $audit && ! InternalAuditAccess::canReportDone($by, $finding) && ! InternalAuditAccess::canSeeFinding($by, $finding)) {
            throw new AuthorizationException('You cannot write on this finding.');
        }
        if (! $finding->status->isOpen()) {
            throw ValidationException::withMessages(['body' => 'This finding is closed.']);
        }
        $this->event($finding, $by, $body, 'comment');
        $to = $audit ? [$finding->owner, $finding->directorate->head] : array_merge([$finding->creator], InternalAuditAccess::managers()->all());
        $this->tell($to, $by, 'On audit finding '.$finding->number, $by->name.': '.Str::limit($body, 200), 'internal-audit.findings.show', [$finding->id], $finding->number);
    }

    private function mustAudit(User $by): void
    {
        if (! InternalAuditAccess::isAuditor($by)) {
            throw new AuthorizationException('Only Internal Audit does this.');
        }
    }
}
