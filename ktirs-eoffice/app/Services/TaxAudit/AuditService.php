<?php

namespace App\Services\TaxAudit;

use App\Enums\AuditOutcome;
use App\Enums\AuditPlanStatus;
use App\Enums\AuditStatus;
use App\Models\AuditCase;
use App\Models\AuditCaseDocument;
use App\Models\AuditCollection;
use App\Models\AuditFinding;
use App\Models\AuditPlan;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Audit\WorkingPaperService;
use App\Support\Attachments;
use App\Support\LegalAccess;
use App\Support\ReferenceNumber;
use App\Support\Roles;
use App\Support\TaxAuditAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The audit plan and each audit case, from selection to closure:
 * planned → notice issued → audit in progress → findings issued → agreed (or objected,
 * revised and issued again) → paid, by instalments or referred to Legal → closed.
 * Every step is written on the case's record and in the audit log.
 */
class AuditService
{
    // ---- The plan --------------------------------------------------------------------

    public function createPlan(array $data, User $by): AuditPlan
    {
        $this->mustBeAuditor($by);
        $plan = new AuditPlan(['year' => $data['year'], 'title' => $data['title'], 'notes' => $data['notes'] ?? null]);
        $plan->status = AuditPlanStatus::Draft;
        $plan->prepared_by = $by->id;
        $plan->save();
        $this->log($by, $plan, 'plan_created', 'Started audit plan "'.$plan->title.'"');

        return $plan;
    }

    public function submitPlan(AuditPlan $plan, User $by): void
    {
        if (! $plan->isEditable() || ! TaxAuditAccess::isAuditor($by)) {
            throw new AuthorizationException('This plan cannot be sent now.');
        }
        if (! $plan->cases()->exists()) {
            throw ValidationException::withMessages(['plan' => 'Add the taxpayers to audit before sending the plan.']);
        }
        $plan->forceFill(['status' => AuditPlanStatus::Submitted, 'submitted_at' => now(), 'return_note' => null])->save();
        $this->log($by, $plan, 'plan_submitted', 'Sent audit plan "'.$plan->title.'" for approval');
        $this->notify($this->managers()->reject(fn ($u) => $u->is($by)), 'Audit plan for approval: '.$plan->title,
            $plan->cases()->count().' taxpayer(s), prepared by '.$by->name.'.', 'tax-audit.plans.show', [$plan->id]);
    }

    public function decidePlan(AuditPlan $plan, User $by, bool $approve, ?string $note): void
    {
        if (! TaxAuditAccess::isManager($by) || ! in_array($plan->status, [AuditPlanStatus::Submitted, AuditPlanStatus::Draft, AuditPlanStatus::Returned], true)) {
            throw new AuthorizationException('Only the Director of Tax Audit & Compliance approves an audit plan.');
        }
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Say what to change.']);
        }
        if ($approve && ! $plan->cases()->exists()) {
            throw ValidationException::withMessages(['plan' => 'The plan has no taxpayers.']);
        }
        $plan->forceFill($approve
            ? ['status' => AuditPlanStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now(), 'return_note' => $note]
            : ['status' => AuditPlanStatus::Returned, 'return_note' => $note])->save();
        $this->log($by, $plan, $approve ? 'plan_approved' : 'plan_returned', ($approve ? 'Approved' : 'Returned').' audit plan "'.$plan->title.'"', ['note' => $note]);
        $to = collect([$plan->preparer])->when($approve, fn ($c) => $c->merge($plan->cases()->with('lead', 'members')->get()->flatMap(fn ($k) => $k->members->push($k->lead))));
        $this->notify($to->filter()->reject(fn ($u) => $u->is($by)), 'Audit plan '.($approve ? 'approved' : 'returned').': '.$plan->title,
            $note ?: ($approve ? 'Audit notices can now be issued.' : ''), 'tax-audit.plans.show', [$plan->id]);
    }

    // ---- Cases -----------------------------------------------------------------------

    /** A taxpayer added to a plan (by an auditor while the plan is open) or an audit opened outside the plan (by a manager). */
    public function openCase(array $data, User $by, ?AuditPlan $plan = null): AuditCase
    {
        if ($plan ? (! $plan->isEditable() || ! TaxAuditAccess::isAuditor($by)) : ! TaxAuditAccess::isManager($by)) {
            throw new AuthorizationException($plan ? 'This plan can no longer be changed.' : 'Only a manager opens an audit outside the plan.');
        }
        $this->checkPeriod($data);

        return DB::transaction(function () use ($data, $by, $plan) {
            $case = new AuditCase(collect($data)->only((new AuditCase)->getFillable())->all());
            $case->number = ReferenceNumber::auditCase();
            $case->audit_plan_id = $plan?->id;
            $case->status = AuditStatus::Planned;
            $case->created_by = $by->id;
            if (! TaxAuditAccess::isManager($by)) {
                $case->lead_id = null; // a manager assigns the team
            }
            $case->save();
            if (TaxAuditAccess::isManager($by) && ! empty($data['member_ids'])) {
                $case->members()->sync($this->teamIds($data['member_ids'], $case->lead_id));
            }
            $this->event($case, 'created', today(), $plan ? 'Added to the plan "'.$plan->title.'". Reason: '.$case->selection_reason : 'Opened outside the plan. Reason: '.$case->selection_reason, $by);
            $this->log($by, $case, 'case_opened', 'Opened audit case '.$case->number.' ('.$case->taxpayer_name.')');
            if ($case->lead_id) {
                $this->tellTeam($case->fresh(), $by, 'Audit case assigned to you: '.$case->taxpayer_name);
            }

            return $case;
        });
    }

    public function updateCase(AuditCase $case, array $data, User $by): void
    {
        if (! TaxAuditAccess::canWorkOn($by, $case) || ! in_array($case->status, [AuditStatus::Planned, AuditStatus::Notified, AuditStatus::InProgress], true)) {
            throw new AuthorizationException('The taxpayer\'s details can be changed until the findings are issued.');
        }
        $this->checkPeriod($data);
        $case->fill(collect($data)->only(['taxpayer_name', 'tin', 'taxpayer_type', 'address', 'phone', 'revenue_centre_id', 'selection_reason', 'audit_type', 'tax_head_ids', 'period_from', 'period_to'])->all())->save();
        $this->log($by, $case, 'case_updated', 'Updated the details of '.$case->number);
    }

    public function assignTeam(AuditCase $case, ?int $leadId, array $memberIds, User $by): void
    {
        if (! TaxAuditAccess::isManager($by) || $case->status === AuditStatus::Closed) {
            throw new AuthorizationException('Only a manager assigns the audit team.');
        }
        $case->forceFill(['lead_id' => $leadId])->save();
        $case->members()->sync($this->teamIds($memberIds, $leadId));
        $case->load('lead', 'members');
        $this->event($case, 'assigned', today(), 'Lead: '.($case->lead?->name ?? 'none').($case->members->isNotEmpty() ? '; team: '.$case->members->pluck('name')->join(', ') : ''), $by);
        $this->log($by, $case, 'team_assigned', 'Assigned the team of '.$case->number);
        $this->tellTeam($case, $by, 'Audit case assigned to you: '.$case->taxpayer_name);
    }

    /** The audit notice goes to the taxpayer, with the records to make available. */
    public function issueNotice(AuditCase $case, CarbonImmutable $on, array $documents, ?string $note, User $by): void
    {
        $this->mustWork($case, $by, [AuditStatus::Planned]);
        if ($case->plan && $case->plan->status !== AuditPlanStatus::Approved) {
            throw ValidationException::withMessages(['issued_on' => 'The audit plan has not been approved yet.']);
        }
        if (! $case->lead_id) {
            throw ValidationException::withMessages(['issued_on' => 'Assign the audit team first.']);
        }
        $this->notFuture($on, 'issued_on');
        DB::transaction(function () use ($case, $on, $documents, $note, $by) {
            $case->forceFill(['status' => AuditStatus::Notified, 'notice_issued_on' => $on])->save();
            $this->addDocuments($case, $documents, $on);
            $this->event($case, 'notice', $on, trim(($note ? $note.' ' : '').($documents ? count($documents).' record(s) requested.' : '')), $by);
            $this->log($by, $case, 'notice_issued', 'Issued the audit notice for '.$case->number);
        });
    }

    public function startAudit(AuditCase $case, CarbonImmutable $on, ?string $note, User $by): void
    {
        $this->mustWork($case, $by, [AuditStatus::Notified]);
        $this->notFuture($on, 'started_on');
        if ($on->lt($case->notice_issued_on)) {
            throw ValidationException::withMessages(['started_on' => 'The audit cannot start before the notice ('.$case->notice_issued_on->format('j M Y').').']);
        }
        $case->forceFill(['status' => AuditStatus::InProgress, 'fieldwork_started_on' => $on])->save();
        $this->event($case, 'fieldwork', $on, $note, $by);
        $this->log($by, $case, 'audit_started', 'Started the audit of '.$case->number);
    }

    /** @param array<int, array{description: string, due_on?: ?string}> $items */
    public function requestDocuments(AuditCase $case, array $items, User $by): void
    {
        $this->mustWork($case, $by, [AuditStatus::Notified, AuditStatus::InProgress, AuditStatus::Objected]);
        $this->addDocuments($case, $items, CarbonImmutable::today());
        $this->event($case, 'documents', today(), count($items).' more record(s) requested: '.collect($items)->pluck('description')->join('; '), $by);
    }

    public function receiveDocument(AuditCaseDocument $doc, CarbonImmutable $on, User $by): void
    {
        $case = AuditCase::findOrFail($doc->audit_case_id);
        if (! TaxAuditAccess::canWorkOn($by, $case)) {
            throw new AuthorizationException;
        }
        $this->notFuture($on, 'received_on');
        $doc->forceFill(['received_on' => $on])->save();
        $this->event($case, 'documents', $on, 'Received: '.$doc->description, $by);
    }

    public function saveFinding(AuditCase $case, array $data, User $by, ?AuditFinding $finding = null): AuditFinding
    {
        $this->mustWork($case, $by, [AuditStatus::InProgress, AuditStatus::Objected]);
        $finding ??= new AuditFinding(['audit_case_id' => $case->id]);
        $finding->fill($data);
        $finding->audit_case_id = $case->id;
        $finding->save();

        return $finding;
    }

    public function deleteFinding(AuditFinding $finding, User $by): void
    {
        $this->mustWork(AuditCase::findOrFail($finding->audit_case_id), $by, [AuditStatus::InProgress, AuditStatus::Objected]);
        $finding->delete();
    }

    /** The findings (the additional assessment) are sent to the taxpayer, who has a set number of days to answer. */
    public function issueFindings(AuditCase $case, CarbonImmutable $on, ?string $note, User $by): void
    {
        $this->mustWork($case, $by, [AuditStatus::InProgress, AuditStatus::Objected]);
        $case->load('findings', 'collections');
        WorkingPaperService::mustAllBeReviewed($case, 'issued_on');
        if ($case->assessed() <= 0) {
            throw ValidationException::withMessages(['issued_on' => 'There is no additional tax in the findings. If none is due, close the case as nil.']);
        }
        $this->notFuture($on, 'issued_on');
        $revised = $case->status === AuditStatus::Objected;
        $due = $on->addDays((int) Setting::get('audit_response_days', 21));
        $case->forceFill(['status' => AuditStatus::FindingsIssued, 'findings_issued_on' => $on, 'response_due_on' => $due, 'response' => null, 'responded_on' => null])->save();
        $this->event($case, $revised ? 'revised' : 'findings', $on, 'Additional tax ₦'.number_format($case->assessed(), 2).'; response due by '.$due->format('j M Y').'.'.($note ? ' '.$note : ''), $by);
        $this->log($by, $case, 'findings_issued', ($revised ? 'Issued revised findings' : 'Issued the findings').' for '.$case->number, ['assessed' => $case->assessed()]);
    }

    public function recordResponse(AuditCase $case, string $response, CarbonImmutable $on, ?string $grounds, User $by): void
    {
        $this->mustWork($case, $by, [AuditStatus::FindingsIssued]);
        $this->notFuture($on, 'responded_on');
        if ($response === 'objected' && blank($grounds)) {
            throw ValidationException::withMessages(['grounds' => 'Give the taxpayer\'s grounds of objection.']);
        }
        $objected = $response === 'objected';
        $case->forceFill([
            'status' => $objected ? AuditStatus::Objected : AuditStatus::Agreed, 'response' => $response, 'responded_on' => $on,
            'objection_grounds' => $objected ? $grounds : $case->objection_grounds,
        ])->save();
        $this->event($case, $objected ? 'objection' : 'response', $on, $objected ? 'Objected: '.$grounds : 'The taxpayer accepted the findings.'.($grounds ? ' '.$grounds : ''), $by);
        $this->log($by, $case, $objected ? 'objection' : 'findings_accepted', ($objected ? 'Recorded an objection on ' : 'Recorded acceptance of the findings on ').$case->number);
        if ($objected) {
            $this->notify($this->managers()->reject(fn ($u) => $u->is($by)), 'Objection to audit findings: '.$case->taxpayer_name, Str::limit($grounds, 150), 'tax-audit.cases.show', [$case->id], $case->number);
        }
    }

    public function agreeInstalments(AuditCase $case, int $count, CarbonImmutable $first, ?string $note, User $by): void
    {
        if (! TaxAuditAccess::isManager($by)) {
            throw new AuthorizationException('A manager agrees payment by instalments.');
        }
        $this->mustWork($case, $by, [AuditStatus::Agreed, AuditStatus::FindingsIssued]);
        $case->load('findings', 'collections');
        $case->forceFill(['status' => AuditStatus::Instalments, 'instalments' => $count, 'first_instalment_on' => $first])->save();
        $this->event($case, 'instalments', today(), $count.' instalments of about ₦'.number_format($case->balance() / max(1, $count), 2).' from '.$first->format('j M Y').'.'.($note ? ' '.$note : ''), $by);
        $this->log($by, $case, 'instalments', 'Agreed payment by instalments on '.$case->number);
    }

    public function recordCollection(AuditCase $case, array $data, User $by): AuditCollection
    {
        $this->mustWork($case, $by, [AuditStatus::FindingsIssued, AuditStatus::Agreed, AuditStatus::Instalments, AuditStatus::Legal, AuditStatus::Objected]);
        $case->load('findings', 'collections');
        $amount = round((float) $data['amount'], 2);
        if ($amount > $case->balance() + 0.004) {
            throw ValidationException::withMessages(['amount' => 'Only ₦'.number_format($case->balance(), 2).' is outstanding on this case.']);
        }
        $on = CarbonImmutable::parse($data['received_on']);
        $this->notFuture($on, 'received_on');
        $collection = $case->collections()->create(['received_on' => $on, 'amount' => $amount, 'reference' => $data['reference'], 'note' => $data['note'] ?? null, 'recorded_by' => $by->id]);
        $case->load('collections');
        $this->event($case, 'payment', $on, '₦'.number_format($amount, 2).' paid ('.$data['reference'].'). Outstanding: ₦'.number_format($case->balance(), 2).'.', $by);
        $this->log($by, $case, 'payment_seen', 'Recorded a payment of ₦'.number_format($amount, 2).' on '.$case->number);
        if ($case->balance() <= 0) {
            $this->notify($this->managers()->reject(fn ($u) => $u->is($by)), 'Audit assessment paid in full: '.$case->taxpayer_name, 'Close the case as settled.', 'tax-audit.cases.show', [$case->id], $case->number);
        }

        return $collection;
    }

    public function referToLegal(AuditCase $case, string $note, User $by): void
    {
        if (! TaxAuditAccess::isManager($by)) {
            throw new AuthorizationException('A manager refers a case to Legal Services.');
        }
        $this->mustWork($case, $by, [AuditStatus::FindingsIssued, AuditStatus::Objected, AuditStatus::Agreed, AuditStatus::Instalments]);
        $case->forceFill(['status' => AuditStatus::Legal, 'referred_on' => today()])->save();
        $this->event($case, 'legal', today(), $note, $by);
        $this->log($by, $case, 'referred_to_legal', 'Referred '.$case->number.' to Legal Services', ['note' => $note]);
        $this->notify(LegalAccess::managers()->reject(fn ($u) => $u->is($by)), 'Tax audit case referred to Legal: '.$case->taxpayer_name, Str::limit($note, 150), 'legal.referrals', [], $case->number);
    }

    public function close(AuditCase $case, AuditOutcome $outcome, ?string $note, User $by): void
    {
        if (! TaxAuditAccess::isManager($by) || $case->status === AuditStatus::Closed) {
            throw new AuthorizationException('A manager closes an audit case.');
        }
        $case->load('findings', 'collections');
        if ($outcome === AuditOutcome::Settled && ($case->assessed() <= 0 || $case->balance() > 0)) {
            throw ValidationException::withMessages(['outcome' => $case->assessed() <= 0 ? 'Nothing was assessed: close it as nil.' : '₦'.number_format($case->balance(), 2).' is still outstanding.']);
        }
        if ($outcome === AuditOutcome::Nil && $case->assessed() > 0 && $case->status !== AuditStatus::InProgress && $case->status !== AuditStatus::Objected) {
            throw ValidationException::withMessages(['outcome' => 'Additional tax was assessed and issued. Revise the findings first, or close it as withdrawn.']);
        }
        if ($outcome !== AuditOutcome::Settled && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Give the reason for closing the case.']);
        }
        $case->forceFill(['status' => AuditStatus::Closed, 'outcome' => $outcome, 'closed_on' => today(), 'closed_by' => $by->id, 'closing_note' => $note])->save();
        $this->event($case, 'closed', today(), $outcome->label().($note ? ': '.$note : ''), $by);
        $this->log($by, $case, 'case_closed', 'Closed '.$case->number.': '.$outcome->label(), ['assessed' => $case->assessed(), 'collected' => $case->collected()]);
        $this->tellTeam($case, $by, 'Audit case closed: '.$case->taxpayer_name);
    }

    public function reopen(AuditCase $case, string $note, User $by): void
    {
        if (! TaxAuditAccess::isManager($by) || $case->status !== AuditStatus::Closed) {
            throw new AuthorizationException('A manager reopens a closed case.');
        }
        $case->forceFill(['status' => $case->findings_issued_on ? AuditStatus::Agreed : ($case->fieldwork_started_on ? AuditStatus::InProgress : AuditStatus::Planned),
            'outcome' => null, 'closed_on' => null, 'closed_by' => null])->save();
        $this->event($case, 'reopened', today(), $note, $by);
        $this->log($by, $case, 'case_reopened', 'Reopened '.$case->number, ['note' => $note]);
    }

    public function addEvent(AuditCase $case, string $kind, CarbonImmutable $on, string $note, User $by, ?array $files = null): void
    {
        if (! TaxAuditAccess::canWorkOn($by, $case)) {
            throw new AuthorizationException;
        }
        $this->notFuture($on, 'happened_on');
        $this->event($case, $kind, $on, $note, $by);
        Attachments::storeMany($files, $case, $by, 'audit_papers');
    }

    /** @return Collection<int, User> */
    public function managers(): Collection
    {
        $head = TaxAuditAccess::department()?->head;

        return User::active()->permission(Roles::MANAGE_TAX_AUDIT)->get()->push($head)->filter(fn ($u) => $u?->is_active)->unique('id')->values();
    }

    // ---- Helpers ---------------------------------------------------------------------

    private function addDocuments(AuditCase $case, array $items, CarbonImmutable $on): void
    {
        foreach ($items as $item) {
            if (filled($item['description'] ?? null)) {
                $case->documentsRequested()->create(['description' => $item['description'], 'requested_on' => $on, 'due_on' => $item['due_on'] ?? null]);
            }
        }
    }

    private function teamIds(array $ids, ?int $leadId): array
    {
        return User::active()->whereIn('id', $ids)->where('id', '!=', $leadId ?? 0)->pluck('id')->all();
    }

    private function checkPeriod(array $data): void
    {
        if (isset($data['period_from'], $data['period_to']) && CarbonImmutable::parse($data['period_to'])->lt(CarbonImmutable::parse($data['period_from']))) {
            throw ValidationException::withMessages(['period_to' => 'The period ends before it starts.']);
        }
    }

    private function notFuture(CarbonImmutable $on, string $field): void
    {
        if ($on->gt(today()->endOfDay())) {
            throw ValidationException::withMessages([$field => 'The date cannot be in the future.']);
        }
    }

    private function mustBeAuditor(User $by): void
    {
        if (! TaxAuditAccess::isAuditor($by)) {
            throw new AuthorizationException('Only Tax Audit & Compliance does this.');
        }
    }

    /** @param AuditStatus[] $allowed */
    private function mustWork(AuditCase $case, User $by, array $allowed): void
    {
        if (! TaxAuditAccess::canWorkOn($by, $case)) {
            throw new AuthorizationException('Only the audit team or a manager works on this case.');
        }
        if (! in_array($case->status, $allowed, true)) {
            throw ValidationException::withMessages(['action' => 'This cannot be done while the case is "'.$case->status->label().'".']);
        }
    }

    private function event(AuditCase $case, string $kind, \DateTimeInterface $on, ?string $note, User $by): void
    {
        $case->events()->create(['kind' => $kind, 'happened_on' => $on, 'note' => $note, 'user_id' => $by->id]);
    }

    private function tellTeam(AuditCase $case, User $by, string $headline): void
    {
        $case->loadMissing('lead', 'members');
        $this->notify($case->members->push($case->lead)->filter()->reject(fn ($u) => $u->is($by)), $headline, $case->number.' · '.$case->periodLabel(), 'tax-audit.cases.show', [$case->id], $case->number);
    }

    private function notify(Collection $to, string $headline, string $detail, string $route, array $params, ?string $reference = null): void
    {
        $to = $to->filter(fn ($u) => $u?->is_active)->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, $route, $params, $reference));
        }
    }

    private function log(User $by, $subject, string $event, string $text, array $props = []): void
    {
        activity('tax_audit')->causedBy($by)->performedOn($subject)->event($event)
            ->withProperties(array_filter($props + ['number' => $subject->number ?? null, 'ip' => request()?->ip()], fn ($v) => $v !== null))->log($text);
    }
}
