<?php

namespace App\Services\InternalAudit;

use App\Enums\EngagementKind;
use App\Enums\EngagementStatus;
use App\Enums\ProgrammeStatus;
use App\Models\AuditEngagement;
use App\Models\AuditProgramme;
use App\Models\Directorate;
use App\Models\User;
use App\Services\Audit\WorkingPaperService;
use App\Support\Attachments;
use App\Support\InternalAuditAccess;
use App\Support\ReferenceNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The year's audit programme and the audits in it. The head of Internal Audit drafts the programme,
 * unit by unit and quarter by quarter, and submits it to the EC, who approves it or returns it
 * with a note. An audit (from the programme or special) is started by its lead, which tells the
 * head of the department and the ED over it; the lead issues the report when fieldwork ends; a
 * manager closes it once its findings are settled, or cancels it with the reason.
 */
class ProgrammeService
{
    use Concerns;

    public function createProgramme(array $data, User $by): AuditProgramme
    {
        $this->mustManage($by);
        if (AuditProgramme::where('year', $data['year'])->exists()) {
            throw ValidationException::withMessages(['year' => 'There is already a programme for '.$data['year'].'.']);
        }
        $programme = AuditProgramme::create(['year' => $data['year'], 'title' => $data['title'], 'notes' => $data['notes'] ?? null,
            'status' => ProgrammeStatus::Draft, 'created_by' => $by->id]);
        $this->event($programme, $by, 'Programme drafted.');
        $this->log($programme, $by, 'programme_created', 'Drafted the internal audit programme for '.$programme->year);

        return $programme;
    }

    public function submit(AuditProgramme $programme, User $by): void
    {
        $this->mustManage($by);
        if ($programme->status !== ProgrammeStatus::Draft) {
            throw ValidationException::withMessages(['programme' => 'Only a draft programme is submitted.']);
        }
        if (! $programme->engagements()->exists()) {
            throw ValidationException::withMessages(['programme' => 'Add the audits planned before submitting the programme.']);
        }
        $programme->forceFill(['status' => ProgrammeStatus::Submitted, 'submitted_at' => now()])->save();
        $this->event($programme, $by, 'Submitted to the Executive Chairman for approval.');
        $this->log($programme, $by, 'programme_submitted', 'Submitted the internal audit programme for '.$programme->year);
        $this->tell(User::active()->get()->filter(fn (User $u) => $u->isEc()), $by, 'Internal audit programme '.$programme->year.' for your approval',
            $programme->engagements()->count().' audits planned. '.$programme->title, 'internal-audit.programmes.show', [$programme->id], 'Programme '.$programme->year);
    }

    /** The EC approves the programme, or returns it to Internal Audit with a note. */
    public function decide(AuditProgramme $programme, bool $approve, ?string $note, User $by): void
    {
        if (! $by->isEc()) {
            throw new AuthorizationException('The Executive Chairman approves the audit programme.');
        }
        if ($programme->status !== ProgrammeStatus::Submitted) {
            throw ValidationException::withMessages(['note' => 'The programme is not waiting for approval.']);
        }
        if (! $approve && ! $note) {
            throw ValidationException::withMessages(['note' => 'Say what should change.']);
        }
        $programme->forceFill($approve ? ['status' => ProgrammeStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now()]
            : ['status' => ProgrammeStatus::Draft, 'submitted_at' => null])->save();
        $this->event($programme, $by, ($approve ? 'Approved' : 'Returned for changes').($note ? ': '.$note : '.'));
        $this->log($programme, $by, $approve ? 'programme_approved' : 'programme_returned', ($approve ? 'Approved' : 'Returned').' the internal audit programme for '.$programme->year);
        $this->tell(InternalAuditAccess::managers(), $by, 'Internal audit programme '.$programme->year.($approve ? ' approved' : ' returned for changes'),
            $note ?: 'Approved by the Executive Chairman.', 'internal-audit.programmes.show', [$programme->id], 'Programme '.$programme->year);
    }

    /** @param array{audit_programme_id?: ?int, kind: string, title: string, directorate_id: int, quarter?: ?int, starts_on?: ?string, ends_on?: ?string, objectives: string, lead_id?: ?int, team_ids?: ?array} $data */
    public function saveEngagement(?AuditEngagement $engagement, array $data, User $by): AuditEngagement
    {
        $this->mustManage($by);
        if ($engagement && $engagement->status !== EngagementStatus::Planned) {
            throw ValidationException::withMessages(['title' => 'Only a planned audit is changed.']);
        }
        $programme = ! empty($data['audit_programme_id']) ? AuditProgramme::findOrFail($data['audit_programme_id']) : null;
        $team = InternalAuditAccess::team()->pluck('id');
        $lead = $data['lead_id'] ?? null;
        $members = array_values(array_unique(array_map('intval', array_diff((array) ($data['team_ids'] ?? []), [$lead]))));
        $errors = [];
        if ($lead && ! $team->contains((int) $lead)) {
            $errors['lead_id'] = 'The lead must be an internal auditor.';
        }
        if (array_diff($members, $team->all())) {
            $errors['team_ids'] = 'Everyone on the team must be an internal auditor.';
        }
        if ($programme && ! empty($data['starts_on']) && (int) substr($data['starts_on'], 0, 4) !== $programme->year) {
            $errors['starts_on'] = 'The audit falls outside '.$programme->year.', the programme\'s year.';
        }
        if ((int) $data['directorate_id'] === InternalAuditAccess::department()?->id) {
            $errors['directorate_id'] = 'Internal Audit does not audit itself.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $fields = [
            'audit_programme_id' => $programme?->id, 'kind' => EngagementKind::from($data['kind']), 'title' => $data['title'], 'directorate_id' => $data['directorate_id'],
            'quarter' => $data['quarter'] ?? null, 'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null,
            'objectives' => $data['objectives'], 'lead_id' => $lead, 'team_ids' => $members,
        ];
        if ($engagement) {
            $engagement->update($fields);
            $this->event($engagement, $by, 'Plan changed.');

            return $engagement;
        }
        $engagement = AuditEngagement::create($fields + ['number' => ReferenceNumber::internalAudit('ENG'), 'status' => EngagementStatus::Planned, 'created_by' => $by->id]);
        $this->event($engagement, $by, $programme ? 'Added to the '.$programme->year.' programme.' : 'Planned as a '.mb_strtolower($engagement->kind->label()).' outside the programme.');
        $this->log($engagement, $by, 'audit_planned', 'Planned '.$engagement->number.' '.$engagement->title);
        if ($programme?->status === ProgrammeStatus::Approved) {
            $this->event($programme, $by, 'Audit added after approval: '.$engagement->number.' '.$engagement->title.'.');
        }

        return $engagement;
    }

    /** Fieldwork starts: the head of the department and its ED are told who is coming and why. */
    public function start(AuditEngagement $engagement, User $by): void
    {
        $this->mustLeadOrManage($engagement, $by);
        if ($engagement->status !== EngagementStatus::Planned) {
            throw ValidationException::withMessages(['engagement' => 'This audit has already started.']);
        }
        $engagement->forceFill(['status' => EngagementStatus::Fieldwork, 'started_at' => now()])->save();
        $this->event($engagement, $by, 'Fieldwork started.');
        $this->log($engagement, $by, 'audit_started', 'Started fieldwork on '.$engagement->number);
        $unit = $engagement->directorate;
        $this->tell([$unit->head, $this->edOf($unit)], $by, 'Internal Audit of '.$unit->name.' begins',
            $engagement->title.'. Team: '.$engagement->team()->pluck('name')->join(', ').'. Objectives: '.$engagement->objectives,
            'internal-audit.engagements.show', [$engagement->id], $engagement->number);
    }

    /** The lead issues the audit report: the summary and the report itself; the findings are already recorded. */
    public function report(AuditEngagement $engagement, string $summary, ?array $files, User $by): void
    {
        $this->mustLeadOrManage($engagement, $by);
        if ($engagement->status !== EngagementStatus::Fieldwork) {
            throw ValidationException::withMessages(['report_summary' => 'Only an audit in fieldwork is reported.']);
        }
        WorkingPaperService::mustAllBeReviewed($engagement, 'report_summary');
        DB::transaction(function () use ($engagement, $summary, $files, $by) {
            $engagement->forceFill(['status' => EngagementStatus::Reported, 'report_summary' => $summary, 'reported_at' => now()])->save();
            Attachments::storeMany($files, $engagement, $by, 'report');
            $this->event($engagement, $by, 'Report issued with '.$engagement->findings()->count().' finding(s).');
        });
        $this->log($engagement, $by, 'audit_reported', 'Issued the report on '.$engagement->number);
        $unit = $engagement->directorate;
        $this->tell(array_merge([$unit->head, $this->edOf($unit)], User::active()->get()->filter(fn (User $u) => $u->isEc())->all()), $by,
            'Internal audit report: '.$engagement->title, $engagement->findings()->count().' finding(s). '.$summary,
            'internal-audit.engagements.show', [$engagement->id], $engagement->number);
    }

    public function close(AuditEngagement $engagement, ?string $note, User $by): void
    {
        $this->mustManage($by);
        if ($engagement->status !== EngagementStatus::Reported) {
            throw ValidationException::withMessages(['closing_note' => 'Only a reported audit is closed.']);
        }
        $open = $engagement->findings()->open()->count();
        if ($open) {
            throw ValidationException::withMessages(['closing_note' => $open.' finding(s) are still open. Close them, or record that management accepted the risk, first.']);
        }
        $engagement->forceFill(['status' => EngagementStatus::Closed, 'closed_at' => now(), 'closing_note' => $note])->save();
        $this->event($engagement, $by, 'Closed'.($note ? ': '.$note : '.'));
        $this->log($engagement, $by, 'audit_closed', 'Closed '.$engagement->number);
    }

    public function cancel(AuditEngagement $engagement, string $reason, User $by): void
    {
        $this->mustManage($by);
        if (! in_array($engagement->status, [EngagementStatus::Planned, EngagementStatus::Fieldwork], true)) {
            throw ValidationException::withMessages(['reason' => 'Only a planned audit, or one in fieldwork, is cancelled.']);
        }
        $wasStarted = $engagement->status === EngagementStatus::Fieldwork;
        $engagement->forceFill(['status' => EngagementStatus::Cancelled, 'closing_note' => $reason, 'closed_at' => now()])->save();
        $this->event($engagement, $by, 'Cancelled: '.$reason);
        $this->log($engagement, $by, 'audit_cancelled', 'Cancelled '.$engagement->number.': '.$reason);
        if ($wasStarted) {
            $this->tell([$engagement->directorate->head], $by, 'Internal audit cancelled: '.$engagement->title, $reason,
                'internal-audit.engagements.show', [$engagement->id], $engagement->number);
        }
    }

    private function edOf(Directorate $unit): ?User
    {
        return $unit->supervising_ed_id ? User::find($unit->supervising_ed_id) : null;
    }

    private function mustManage(User $by): void
    {
        if (! InternalAuditAccess::isManager($by)) {
            throw new AuthorizationException('The head of Internal Audit (or an internal audit manager) does this.');
        }
    }

    private function mustLeadOrManage(AuditEngagement $engagement, User $by): void
    {
        if (! InternalAuditAccess::isManager($by) && $engagement->lead_id !== $by->id) {
            throw new AuthorizationException('The audit\'s lead (or an internal audit manager) does this.');
        }
    }
}
