<?php

namespace App\Services\Intel;

use App\Enums\IntelCaseStatus;
use App\Enums\IntelClassification;
use App\Enums\IntelOutcome;
use App\Enums\Urgency;
use App\Models\IntelCase;
use App\Models\IntelCaseMember;
use App\Models\IntelCustody;
use App\Models\IntelEscalation;
use App\Models\IntelEvidence;
use App\Models\IntelFinding;
use App\Models\IntelHistory;
use App\Models\IntelReport;
use App\Models\IntelTip;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\HrAccess;
use App\Support\IntelAccess;
use App\Support\ReferenceNumber;
use App\Support\Roles;
use App\Support\WorkingDays;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Intelligence & Investigation: information given by staff; cases opened, investigated, sent for review and
 * closed with an outcome; evidence with its chain of custody; field reports; findings; escalations. Every step
 * is written to the case history. Notices never carry a title or details, only the case number.
 */
class IntelService
{
    public const KINDS = [
        'investigation' => 'Investigation', 'intelligence' => 'Intelligence gathering', 'tax_evasion' => 'Tax evasion',
        'fraud' => 'Fraud', 'corruption' => 'Corruption', 'staff_misconduct' => 'Staff misconduct',
        'background_check' => 'Background check', 'surveillance' => 'Surveillance', 'other' => 'Other',
    ];

    public const RISKS = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];

    // ------------------------------------------------------------------ information (tips)

    /** @param array{subject: string, details: string, about?: string|null, hide_name?: bool} $data */
    public function giveTip(User $reporter, array $data, array $papers = []): IntelTip
    {
        $tip = DB::transaction(function () use ($reporter, $data, $papers) {
            $tip = IntelTip::create([
                'number' => ReferenceNumber::intelTip(), 'subject' => trim($data['subject']), 'details' => trim($data['details']),
                'about' => $this->clean($data['about'] ?? null), 'reporter_id' => $reporter->id, 'hide_name' => (bool) ($data['hide_name'] ?? false),
                'status' => 'received',
            ]);
            Attachments::storeMany($papers, $tip, $reporter);

            return $tip;
        });
        $this->notify($this->tipHandlers(), 'Information received', 'New information '.$tip->number.' is waiting.', 'intelligence.tips.show', ['tip' => $tip->id], $tip->number);

        return $tip;
    }

    public function fileTip(IntelTip $tip, string $note, User $by): void
    {
        $this->mustHandleTip($tip, $by);
        $tip->update(['status' => 'filed', 'handled_by' => $by->id, 'handled_at' => now(), 'note' => trim($note)]);
        $this->notifyReporter($tip);
    }

    /** Thanks the reporter without telling them anything about a case. */
    private function notifyReporter(IntelTip $tip): void
    {
        if ($tip->reporter?->is_active) {
            Notification::send($tip->reporter, new OfficeNotice('Your information has been looked into', 'Thank you. Information '.$tip->number.' has been dealt with.',
                'intelligence.tips.show', ['tip' => $tip->id], $tip->number));
        }
    }

    private function mustHandleTip(IntelTip $tip, User $by): void
    {
        if (! IntelAccess::handlesTips($by)) {
            throw new AuthorizationException('Only the head of Intelligence & Investigation or the EC deals with information given.');
        }
        if ($tip->status !== 'received') {
            throw ValidationException::withMessages(['tip' => 'This information has already been dealt with.']);
        }
    }

    // ------------------------------------------------------------------ cases

    /**
     * @param array{kind: string, title: string, summary: string, classification: string, subject_name?: string|null, subject_tin?: string|null,
     *   subject_org?: string|null, subject_user_id?: int|null, source?: string|null, risk: string, urgency: string, lead_id: int, target_on?: string|null} $data
     */
    public function open(array $data, User $by, array $papers = [], ?IntelTip $tip = null): IntelCase
    {
        if (! IntelAccess::canOpenCase($by)) {
            throw new AuthorizationException('Only intelligence officers and the EC open cases.');
        }
        if ($tip) {
            $this->mustHandleTip($tip, $by);
        }
        $this->checkClassification($data['classification'], $by);
        $lead = $this->checkLead((int) $data['lead_id'], $data['subject_user_id'] ?? null);
        $this->checkTarget($data['target_on'] ?? null);

        $case = DB::transaction(function () use ($data, $by, $papers, $tip, $lead) {
            $case = IntelCase::create([
                ...$this->details($data), 'number' => ReferenceNumber::intelCase(), 'lead_id' => $lead->id, 'opened_by' => $by->id,
                'tip_id' => $tip?->id, 'status' => IntelCaseStatus::Open,
                'target_on' => $data['target_on'] ?? WorkingDays::add(today(), (int) Setting::get('intel_case_days', 20))->toDateString(),
            ]);
            $headSees = IntelAccess::isHead($by) && $case->classification !== IntelClassification::Secret;
            if (! $by->isEc() && ! $by->is($lead) && ! $headSees) {
                IntelCaseMember::create(['intel_case_id' => $case->id, 'user_id' => $by->id, 'level' => 'contribute', 'reason' => 'Opened the case', 'granted_by' => $by->id]);
            }
            Attachments::storeMany($papers, $case, $by);
            $this->log($case, $by, 'opened', $tip ? 'From information '.$tip->number : null);
            if ($tip) {
                $tip->update(['status' => 'case_opened', 'case_id' => $case->id, 'handled_by' => $by->id, 'handled_at' => now()]);
            }

            return $case;
        });
        if ($tip) {
            $this->notifyReporter($tip);
        }
        if (! $lead->is($by)) {
            $this->notifyCase($case, [$lead], 'Intelligence case assigned to you');
        }

        return $case;
    }

    public function change(IntelCase $case, array $data, User $by): void
    {
        $this->mustManage($case, $by);
        $this->checkClassification($data['classification'], $by, $case);
        if (! empty($data['subject_user_id']) && (int) $data['subject_user_id'] === $case->lead_id) {
            throw ValidationException::withMessages(['subject_user_id' => 'The lead officer cannot be the subject of the case.']);
        }
        if (! empty($data['target_on']) && $data['target_on'] !== $case->target_on?->toDateString()) {
            $this->checkTarget($data['target_on']);
        }
        $case->fill([...$this->details($data), 'target_on' => $data['target_on'] ?? $case->target_on]);
        $changed = array_keys($case->getDirty());
        if ($changed === []) {
            return;
        }
        if ($case->isDirty('subject_user_id') && $case->subject_user_id) {
            IntelCaseMember::where('intel_case_id', $case->id)->where('user_id', $case->subject_user_id)->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'revoked_by' => $by->id]);
        }
        $case->save();
        $this->log($case, $by, 'changed', 'Changed: '.collect($changed)->map(fn ($f) => str_replace('_', ' ', $f))->join(', '));
    }

    public function start(IntelCase $case, User $by): void
    {
        $this->mustLead($case, $by);
        $this->mustBe($case, [IntelCaseStatus::Open]);
        $case->update(['status' => IntelCaseStatus::Investigating]);
        $this->log($case, $by, 'started');
    }

    public function sendForReview(IntelCase $case, string $note, User $by): void
    {
        $this->mustLead($case, $by);
        $this->mustBe($case, [IntelCaseStatus::Open, IntelCaseStatus::Investigating]);
        $case->update(['status' => IntelCaseStatus::Review]);
        $this->log($case, $by, 'for_review', trim($note));
        $this->notifyCase($case, $this->managers($case)->reject(fn ($u) => $u->is($by)), 'Intelligence case for review');
    }

    public function returnCase(IntelCase $case, string $note, User $by): void
    {
        $this->mustManage($case, $by);
        $this->mustBe($case, [IntelCaseStatus::Review]);
        $case->update(['status' => IntelCaseStatus::Investigating]);
        $this->log($case, $by, 'returned', trim($note));
        $this->notifyCase($case, array_filter([$case->lead]), 'Intelligence case returned to you');
    }

    public function shelve(IntelCase $case, string $note, User $by): void
    {
        $this->mustManage($case, $by);
        $this->mustBe($case, [IntelCaseStatus::Open, IntelCaseStatus::Investigating, IntelCaseStatus::Review]);
        $case->update(['status' => IntelCaseStatus::Shelved]);
        $this->log($case, $by, 'shelved', trim($note));
    }

    public function resume(IntelCase $case, User $by): void
    {
        $this->mustManage($case, $by);
        $this->mustBe($case, [IntelCaseStatus::Shelved]);
        $case->update(['status' => IntelCaseStatus::Investigating, 'reminded_at' => null]);
        $this->log($case, $by, 'resumed');
    }

    public function close(IntelCase $case, string $outcome, string $note, User $by): void
    {
        $this->mustManage($case, $by);
        $this->mustBe($case, [IntelCaseStatus::Open, IntelCaseStatus::Investigating, IntelCaseStatus::Review, IntelCaseStatus::Shelved]);
        $outcome = IntelOutcome::from($outcome);
        $case->update(['status' => IntelCaseStatus::Closed, 'outcome' => $outcome, 'outcome_note' => trim($note), 'closed_at' => now(), 'closed_by' => $by->id]);
        $this->log($case, $by, 'closed', $outcome->label().'. '.trim($note));
        $this->notifyCase($case, array_filter([$case->lead && ! $case->lead->is($by) ? $case->lead : null]), 'Intelligence case closed');
    }

    public function reopen(IntelCase $case, string $note, User $by): void
    {
        $this->mustManage($case, $by);
        $this->mustBe($case, [IntelCaseStatus::Closed]);
        $case->update(['status' => IntelCaseStatus::Investigating, 'outcome' => null, 'outcome_note' => null, 'closed_at' => null, 'closed_by' => null, 'reminded_at' => null]);
        $this->log($case, $by, 'reopened', trim($note));
        $this->notifyCase($case, array_filter([$case->lead && ! $case->lead->is($by) ? $case->lead : null]), 'Intelligence case reopened');
    }

    public function setLead(IntelCase $case, int $leadId, User $by): void
    {
        $this->mustManage($case, $by);
        if ($leadId === $case->lead_id) {
            return;
        }
        $lead = $this->checkLead($leadId, $case->subject_user_id);
        $old = $case->lead;
        $case->update(['lead_id' => $lead->id]);
        $this->log($case, $by, 'lead', ($old?->name ?? '–').' to '.$lead->name);
        if (! $lead->is($by)) {
            $this->notifyCase($case, [$lead], 'Intelligence case assigned to you');
        }
    }

    public function grant(IntelCase $case, User $user, string $level, string $reason, User $by): void
    {
        $this->mustManage($case, $by);
        if (! $user->is_active) {
            throw ValidationException::withMessages(['user_id' => $user->name.' is not active.']);
        }
        if ($case->subject_user_id === $user->id) {
            throw ValidationException::withMessages(['user_id' => 'The subject of a case can never be given access to it.']);
        }
        if (! in_array($level, ['view', 'contribute'], true)) {
            throw ValidationException::withMessages(['level' => 'Choose view or contribute.']);
        }
        IntelCaseMember::updateOrCreate(['intel_case_id' => $case->id, 'user_id' => $user->id],
            ['level' => $level, 'reason' => trim($reason), 'granted_by' => $by->id, 'revoked_at' => null, 'revoked_by' => null]);
        $case->unsetRelation('activeMembers');
        $this->log($case, $by, 'granted', $user->name.' ('.($level === 'contribute' ? 'may add work' : 'may read').'): '.trim($reason));
        $this->notifyCase($case, [$user], 'You have been given access to an intelligence case');
    }

    public function revoke(IntelCase $case, IntelCaseMember $member, User $by): void
    {
        $this->mustManage($case, $by);
        if ($member->intel_case_id !== $case->id || $member->revoked_at) {
            throw ValidationException::withMessages(['member' => 'This person no longer has access.']);
        }
        $member->update(['revoked_at' => now(), 'revoked_by' => $by->id]);
        $case->unsetRelation('activeMembers');
        $this->log($case, $by, 'revoked', $member->user->name);
    }

    // ------------------------------------------------------------------ work on a case

    /** @param array{kind: string, title: string, description?: string|null, source?: string|null, location?: string|null, collected_on: string} $data */
    public function addEvidence(IntelCase $case, array $data, User $by, array $papers = []): IntelEvidence
    {
        $this->mustContribute($case, $by);
        if (Carbon::parse($data['collected_on'])->gt(today())) {
            throw ValidationException::withMessages(['collected_on' => 'The date collected cannot be in the future.']);
        }

        return DB::transaction(function () use ($case, $data, $by, $papers) {
            $n = $case->evidence()->count() + 1;
            $item = IntelEvidence::create([
                'intel_case_id' => $case->id, 'number' => sprintf('EV-%02d', $n), 'kind' => $data['kind'], 'title' => trim($data['title']),
                'description' => $this->clean($data['description'] ?? null), 'source' => $this->clean($data['source'] ?? null),
                'location' => $this->clean($data['location'] ?? null), 'collected_on' => $data['collected_on'],
                'collected_by' => $by->id, 'held_by' => $by->id, 'status' => 'held',
            ]);
            IntelCustody::create(['intel_evidence_id' => $item->id, 'action' => 'received', 'from_name' => $item->source, 'to_user_id' => $by->id,
                'recorded_by' => $by->id, 'happened_at' => now()]);
            Attachments::storeMany($papers, $item, $by);
            $this->log($case, $by, 'evidence', $item->number.' '.$item->title);

            return $item;
        });
    }

    /** @param array{action: string, to_user_id?: int|null, to_name?: string|null, note?: string|null, happened_at?: string|null} $data */
    public function recordCustody(IntelEvidence $item, array $data, User $by): IntelCustody
    {
        $case = $item->intelCase;
        $this->mustContribute($case, $by);
        $action = $data['action'];
        if (! array_key_exists($action, IntelCustody::ACTIONS) || $action === 'received') {
            throw ValidationException::withMessages(['action' => 'Choose what happened to the item.']);
        }
        if (! $item->isHeld()) {
            throw ValidationException::withMessages(['action' => 'This item is no longer held by the Service.']);
        }
        $toUser = ! empty($data['to_user_id']) ? User::active()->find($data['to_user_id']) : null;
        $toName = $this->clean($data['to_name'] ?? null);
        if ($action === 'transferred' && ! $toUser && ! $toName) {
            throw ValidationException::withMessages(['to_user_id' => 'Say who the item was handed to.']);
        }
        if (in_array($action, ['returned', 'released'], true) && ! $toName && ! $toUser) {
            throw ValidationException::withMessages(['to_name' => 'Say who the item went to.']);
        }
        $happened = ! empty($data['happened_at']) ? Carbon::parse($data['happened_at']) : now();
        if ($happened->gt(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['happened_at' => 'The time cannot be in the future.']);
        }

        return DB::transaction(function () use ($item, $case, $action, $toUser, $toName, $data, $happened, $by) {
            $line = IntelCustody::create([
                'intel_evidence_id' => $item->id, 'action' => $action, 'from_name' => $item->holderName(), 'to_user_id' => $toUser?->id,
                'to_name' => $toUser ? null : $toName, 'note' => $this->clean($data['note'] ?? null), 'recorded_by' => $by->id, 'happened_at' => $happened,
            ]);
            $update = match ($action) {
                'transferred' => ['held_by' => $toUser?->id, 'held_by_name' => $toUser ? null : $toName],
                'examined' => ['status' => 'examined'],
                'returned', 'released' => ['status' => $action, 'held_by' => null, 'held_by_name' => $toUser?->name ?? $toName],
                'destroyed' => ['status' => 'destroyed', 'held_by' => null, 'held_by_name' => null],
            };
            $item->update($update);
            $this->log($case, $by, 'custody', $item->number.': '.$line->label().($line->toName() ? ' to '.$line->toName() : ''));

            return $line;
        });
    }

    /** @param array{title: string, report_on: string, location?: string|null, activity: string, observations: string, recommendation?: string|null} $data */
    public function addReport(IntelCase $case, array $data, User $by, array $papers = []): IntelReport
    {
        $this->mustContribute($case, $by);
        if (Carbon::parse($data['report_on'])->gt(today())) {
            throw ValidationException::withMessages(['report_on' => 'The date cannot be in the future.']);
        }
        $report = DB::transaction(function () use ($case, $data, $by, $papers) {
            $report = IntelReport::create([
                'intel_case_id' => $case->id, 'number' => sprintf('FR-%02d', $case->reports()->count() + 1), 'title' => trim($data['title']),
                'report_on' => $data['report_on'], 'location' => $this->clean($data['location'] ?? null), 'activity' => trim($data['activity']),
                'observations' => trim($data['observations']), 'recommendation' => $this->clean($data['recommendation'] ?? null),
                'prepared_by' => $by->id, 'status' => 'submitted',
            ]);
            Attachments::storeMany($papers, $report, $by);
            $this->log($case, $by, 'report', $report->number.' '.$report->title);

            return $report;
        });
        $this->notifyCase($case, $this->managers($case)->reject(fn ($u) => $u->is($by)), 'Field report on an intelligence case');

        return $report;
    }

    public function reviewReport(IntelReport $report, bool $accept, ?string $note, User $by): void
    {
        $case = $report->intelCase;
        $this->mustManage($case, $by);
        if ($report->status !== 'submitted') {
            throw ValidationException::withMessages(['report' => 'This report has already been reviewed.']);
        }
        if (! $accept && ! trim((string) $note)) {
            throw ValidationException::withMessages(['review_note' => 'Say what more is needed.']);
        }
        $report->update(['status' => $accept ? 'accepted' : 'returned', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $this->clean($note)]);
        $this->log($case, $by, 'report_reviewed', $report->number.' '.($accept ? 'accepted' : 'returned').($note ? ': '.trim($note) : ''));
        if ($report->author && ! $report->author->is($by)) {
            $this->notifyCase($case, [$report->author], 'Your field report was '.($accept ? 'accepted' : 'returned'));
        }
    }

    /** @param array{title: string, description: string, severity: string, recommendation?: string|null, evidence_ids?: array<int>|null} $data */
    public function addFinding(IntelCase $case, array $data, User $by): IntelFinding
    {
        $this->mustContribute($case, $by);
        $ids = collect($data['evidence_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isNotEmpty() && $case->evidence()->whereIn('id', $ids)->count() !== $ids->count()) {
            throw ValidationException::withMessages(['evidence_ids' => 'Link only evidence logged on this case.']);
        }
        $finding = IntelFinding::create([
            'intel_case_id' => $case->id, 'title' => trim($data['title']), 'description' => trim($data['description']), 'severity' => $data['severity'],
            'recommendation' => $this->clean($data['recommendation'] ?? null), 'evidence_ids' => $ids->all() ?: null, 'status' => 'open', 'recorded_by' => $by->id,
        ]);
        $this->log($case, $by, 'finding', $finding->title);

        return $finding;
    }

    public function decideFinding(IntelFinding $finding, string $status, User $by): void
    {
        $case = $finding->intelCase;
        $this->mustManage($case, $by);
        if (! in_array($status, ['substantiated', 'unsubstantiated'], true)) {
            throw ValidationException::withMessages(['status' => 'Choose substantiated or not substantiated.']);
        }
        $finding->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now()]);
        $this->log($case, $by, 'finding_decided', $finding->title.': '.IntelFinding::STATUSES[$status]);
    }

    /**
     * To a member of staff (who is given read access and a notice) or, by the EC or head only, to a body outside the Service.
     *
     * @param  array{to_user_id?: int|null, to_body?: string|null, reason: string, reference?: string|null}  $data
     */
    public function escalate(IntelCase $case, array $data, User $by): IntelEscalation
    {
        $this->mustContribute($case, $by);
        $to = ! empty($data['to_user_id']) ? User::active()->find($data['to_user_id']) : null;
        $body = $this->clean($data['to_body'] ?? null);
        if (! $to && ! $body) {
            throw ValidationException::withMessages(['to_user_id' => 'Choose whom to escalate to.']);
        }
        if ($to && $case->subject_user_id === $to->id) {
            throw ValidationException::withMessages(['to_user_id' => 'A case cannot be escalated to its subject.']);
        }
        if ($to && $to->is($by)) {
            throw ValidationException::withMessages(['to_user_id' => 'Choose someone other than yourself.']);
        }
        if (! $to && ! IntelAccess::isManager($by)) {
            throw new AuthorizationException('Only the EC or the head of the unit refers a case outside the Service.');
        }

        $escalation = DB::transaction(function () use ($case, $data, $by, $to, $body) {
            $escalation = IntelEscalation::create([
                'intel_case_id' => $case->id, 'to_user_id' => $to?->id, 'to_body' => $to ? null : $body, 'reason' => trim($data['reason']),
                'reference' => $this->clean($data['reference'] ?? null), 'escalated_by' => $by->id, 'status' => 'sent',
            ]);
            if ($to && ! IntelAccess::seesCase($to, $case)) {
                IntelCaseMember::updateOrCreate(['intel_case_id' => $case->id, 'user_id' => $to->id],
                    ['level' => 'view', 'reason' => 'Escalated to them', 'granted_by' => $by->id, 'revoked_at' => null, 'revoked_by' => null]);
                $case->unsetRelation('activeMembers');
            }
            $this->log($case, $by, 'escalated', 'To '.$escalation->toName().': '.$escalation->reason);

            return $escalation;
        });
        if ($to) {
            $this->notifyCase($case, [$to], 'Intelligence case escalated to you');
        }

        return $escalation;
    }

    public function acknowledge(IntelEscalation $escalation, User $by): void
    {
        if (! IntelAccess::canAnswerEscalation($by, $escalation) || $escalation->status !== 'sent') {
            throw new AuthorizationException('Only the person it was escalated to acknowledges it.');
        }
        $escalation->update(['status' => 'acknowledged', 'acknowledged_at' => now()]);
        $this->log($escalation->intelCase, $by, 'escalation_ack');
        $this->notifyCase($escalation->intelCase, array_filter([$escalation->escalator]), 'Escalation acknowledged');
    }

    /** The response: by the person it went to or, for a body outside, by the EC or head. */
    public function recordAction(IntelEscalation $escalation, string $response, User $by): void
    {
        $case = $escalation->intelCase;
        $allowed = $escalation->isInternal() ? IntelAccess::canAnswerEscalation($by, $escalation) : IntelAccess::canManage($by, $case);
        if (! $allowed || $escalation->status === 'actioned') {
            throw new AuthorizationException('You cannot record action on this escalation.');
        }
        $escalation->update(['status' => 'actioned', 'response' => trim($response), 'actioned_at' => now(), 'acknowledged_at' => $escalation->acknowledged_at ?? now()]);
        $this->log($case, $by, 'escalation_action', trim($response));
        if ($escalation->isInternal()) {
            $this->notifyCase($case, array_filter([$escalation->escalator]), 'Action taken on an escalation');
        }
    }

    public function note(IntelCase $case, ?string $body, User $by, array $papers = []): void
    {
        $this->mustContribute($case, $by);
        $body = $this->clean($body);
        if (! $body && $papers === []) {
            throw ValidationException::withMessages(['body' => 'Write a note or add papers.']);
        }
        DB::transaction(function () use ($case, $body, $by, $papers) {
            Attachments::storeMany($papers, $case, $by);
            $this->log($case, $by, $body ? 'note' : 'file', $body ?? count($papers).' paper(s) added');
            if ($body && $papers !== []) {
                $this->log($case, $by, 'file', count($papers).' paper(s) added');
            }
        });
    }

    /** Logs an opening of the case at most once an hour for each person. */
    public function logView(IntelCase $case, User $by): void
    {
        $recent = IntelHistory::where('intel_case_id', $case->id)->where('user_id', $by->id)->where('action', 'viewed')
            ->where('created_at', '>=', now()->subHour())->exists();
        if (! $recent) {
            $this->log($case, $by, 'viewed');
        }
    }

    public function log(IntelCase $case, User $by, string $action, ?string $body = null): IntelHistory
    {
        return IntelHistory::create(['intel_case_id' => $case->id, 'user_id' => $by->id, 'action' => $action, 'body' => $body, 'ip' => request()?->ip()]);
    }

    // ------------------------------------------------------------------ people

    /** Officers who may lead a case. */
    public function leads(): Collection
    {
        $head = IntelAccess::head();

        return User::active()->permission(Roles::DO_INTEL)->orderBy('name')->get()
            ->when($head, fn ($c) => $c->push($head))->unique('id')->sortBy('name')->values();
    }

    /** The EC and the head, where each may see the case. @return Collection<int, User> */
    public function managers(IntelCase $case): Collection
    {
        return collect([HrAccess::chairman(), IntelAccess::head()])->filter()->unique('id')
            ->filter(fn (User $u) => IntelAccess::seesCase($u, $case))->values();
    }

    /** Who deals with information: the head, or the EC when there is no head. */
    public function tipHandlers(): array
    {
        return array_values(array_filter([IntelAccess::head() ?? HrAccess::chairman()]));
    }

    // ------------------------------------------------------------------ helpers

    private function details(array $data): array
    {
        return [
            'kind' => $data['kind'], 'title' => trim($data['title']), 'summary' => trim($data['summary']), 'classification' => $data['classification'],
            'subject_name' => $this->clean($data['subject_name'] ?? null), 'subject_tin' => $this->clean($data['subject_tin'] ?? null),
            'subject_org' => $this->clean($data['subject_org'] ?? null), 'subject_user_id' => ($data['subject_user_id'] ?? null) ?: null,
            'source' => $this->clean($data['source'] ?? null), 'risk' => $data['risk'], 'urgency' => $data['urgency'] ?? Urgency::Normal->value,
        ];
    }

    private function checkClassification(string $value, User $by, ?IntelCase $case = null): void
    {
        $c = IntelClassification::tryFrom($value);
        if (! $c) {
            throw ValidationException::withMessages(['classification' => 'Choose a classification.']);
        }
        if ($c === IntelClassification::Secret && ! IntelAccess::isManager($by) && $case?->classification !== IntelClassification::Secret) {
            throw ValidationException::withMessages(['classification' => 'Only the EC or the head of the unit marks a case secret.']);
        }
    }

    private function checkLead(int $leadId, $subjectUserId): User
    {
        $lead = User::active()->find($leadId);
        if (! $lead || (! IntelAccess::isOfficer($lead) && ! $lead->isEc())) {
            throw ValidationException::withMessages(['lead_id' => 'The lead must be an intelligence officer.']);
        }
        if ($subjectUserId && (int) $subjectUserId === $lead->id) {
            throw ValidationException::withMessages(['lead_id' => 'The lead officer cannot be the subject of the case.']);
        }

        return $lead;
    }

    private function checkTarget(?string $date): void
    {
        if ($date && Carbon::parse($date)->lt(today())) {
            throw ValidationException::withMessages(['target_on' => 'The target date cannot be in the past.']);
        }
    }

    private function mustBe(IntelCase $case, array $statuses): void
    {
        if (! in_array($case->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => 'This cannot be done while the case is '.strtolower($case->status->label()).'.']);
        }
    }

    private function mustManage(IntelCase $case, User $by): void
    {
        if (! IntelAccess::canManage($by, $case)) {
            throw new AuthorizationException('Only the EC or the head of the unit does this.');
        }
    }

    private function mustLead(IntelCase $case, User $by): void
    {
        if (! IntelAccess::canLead($by, $case)) {
            throw new AuthorizationException('Only the lead officer or the head of the unit does this.');
        }
    }

    private function mustContribute(IntelCase $case, User $by): void
    {
        if (! IntelAccess::canContribute($by, $case)) {
            throw new AuthorizationException('You cannot add work to this case.');
        }
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** A notice with nothing but the case number: the title and details stay in the case. */
    private function notifyCase(IntelCase $case, iterable $users, string $headline): void
    {
        $this->notify($users, $headline, 'Case '.$case->number.'.', 'intelligence.cases.show', ['case' => $case->id], $case->number);
    }

    private function notify(iterable $users, string $headline, string $detail, string $route, array $params, string $reference): void
    {
        $to = collect($users)->filter(fn ($u) => $u instanceof User && $u->is_active)->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, $route, $params, $reference));
        }
    }
}
