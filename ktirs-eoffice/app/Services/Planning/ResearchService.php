<?php

namespace App\Services\Planning;

use App\Enums\Rank;
use App\Models\ResearchProject;
use App\Models\User;
use App\Services\Concerns\KeepsUnitTrail;
use App\Support\Attachments;
use App\Support\HrAccess;
use App\Support\PlanningAccess;
use App\Support\ReferenceNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Research projects: proposed by PRS, approved by the Director (or the EC), carried out by a lead and team, and
 * closed when the report is accepted. The EDs, the EC and the unit that asked for it are told of the findings.
 */
class ResearchService
{
    use KeepsUnitTrail;

    protected function logName(): string
    {
        return 'planning';
    }

    /** @param UploadedFile[]|null $files */
    public function propose(array $data, ?array $files, User $by): ResearchProject
    {
        return DB::transaction(function () use ($data, $files, $by) {
            $project = new ResearchProject($this->details($data));
            $project->number = ReferenceNumber::planning('RES');
            $project->status = 'proposed';
            $project->created_by = $by->id;
            $project->save();
            Attachments::storeMany($files, $project, $by, 'proposal');
            $this->event($project, $by, 'Proposed, with '.$project->lead->name.' as lead.');
            $this->log($project, $by, 'proposed', 'Proposed research '.$project->number);
            $approver = PlanningAccess::researchApprover($by);
            $this->tell([$approver], $by, 'Research proposal for approval', $project->number.': '.$project->title.'.', 'planning.research.show', ['project' => $project->id], $project->number);

            return $project;
        });
    }

    public function update(ResearchProject $project, array $data, User $by): void
    {
        if (! in_array($project->status, ['proposed', 'approved', 'in_progress'], true)) {
            throw ValidationException::withMessages(['title' => 'This project can no longer be changed.']);
        }
        $project->fill($this->details($data))->save();
        $this->event($project, $by, 'Details changed.');
    }

    private function details(array $data): array
    {
        $team = array_values(array_unique(array_diff(array_map('intval', $data['team_ids'] ?? []), [(int) $data['lead_id']])));

        return collect($data)->only(['title', 'kind', 'directorate_id', 'objectives', 'methodology', 'scope', 'lead_id', 'starts_on', 'ends_on', 'budget'])->all()
            + ['team_ids' => $team ?: null];
    }

    public function decide(ResearchProject $project, bool $approve, ?string $note, User $by): void
    {
        $this->assertStatus($project, ['proposed']);
        if (! $approve && trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => 'Say why it is not approved.']);
        }
        $project->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note ? trim($note) : null])->save();
        $this->event($project, $by, ($approve ? 'Approved' : 'Not approved').($note ? ': '.trim($note) : '.'));
        $this->log($project, $by, $approve ? 'approved' : 'rejected', ($approve ? 'Approved' : 'Did not approve').' research '.$project->number);
        $this->tell(array_merge([$project->lead, $project->creator], $project->team()->all()), $by, $approve ? 'Research approved' : 'Research not approved',
            $project->number.': '.$project->title.'.', 'planning.research.show', ['project' => $project->id], $project->number);
    }

    public function start(ResearchProject $project, User $by): void
    {
        $this->assertStatus($project, ['approved']);
        $project->status = 'in_progress';
        $project->starts_on ??= today();
        $project->save();
        $this->event($project, $by, 'Work started.');
    }

    /** @param UploadedFile[]|null $files */
    public function submitReport(ResearchProject $project, array $data, ?array $files, User $by): void
    {
        $this->assertStatus($project, ['in_progress']);
        if (! $files && ! $project->attachments()->where('category', 'report')->exists()) {
            throw ValidationException::withMessages(['attachments' => 'Attach the report.']);
        }
        DB::transaction(function () use ($project, $data, $files, $by) {
            Attachments::storeMany($files, $project, $by, 'report');
            $project->forceFill(['findings' => trim($data['findings']), 'recommendations' => trim($data['recommendations']), 'status' => 'report_submitted', 'submitted_at' => now()])->save();
            $this->event($project, $by, 'Report sent for acceptance.');
            $this->log($project, $by, 'report', 'Sent the report on research '.$project->number);
            $this->tell([PlanningAccess::researchApprover($project->creator)], $by, 'Research report for acceptance', $project->number.': '.$project->title.'.', 'planning.research.show', ['project' => $project->id], $project->number);
        });
    }

    public function review(ResearchProject $project, bool $accept, ?string $note, User $by): void
    {
        $this->assertStatus($project, ['report_submitted']);
        if (! $accept && trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => 'Say what more is needed.']);
        }
        if ($accept) {
            $project->forceFill(['status' => 'completed', 'accepted_by' => $by->id, 'accepted_at' => now()])->save();
            $this->event($project, $by, 'Report accepted'.($note ? ': '.trim($note) : '.'));
            $unitHead = $project->directorate?->head;
            $eds = User::active()->where('rank', Rank::ExecutiveDirector->value)->get()->all();
            $this->tell(array_merge([HrAccess::chairman(), $unitHead, $project->lead], $eds), $by, 'Research findings available',
                $project->number.': '.$project->title.'.', 'planning.research.show', ['project' => $project->id], $project->number);
        } else {
            $project->forceFill(['status' => 'in_progress', 'submitted_at' => null])->save();
            $this->event($project, $by, 'Report returned: '.trim($note));
            $this->tell([$project->lead], $by, 'Research report returned', $project->number.': '.trim($note), 'planning.research.show', ['project' => $project->id], $project->number);
        }
        $this->log($project, $by, $accept ? 'accepted' : 'returned', ($accept ? 'Accepted' : 'Returned').' the report on research '.$project->number);
    }

    public function cancel(ResearchProject $project, string $reason, User $by): void
    {
        $this->assertStatus($project, ['proposed', 'approved', 'in_progress']);
        $project->update(['status' => 'cancelled']);
        $this->event($project, $by, 'Cancelled: '.trim($reason));
        $this->log($project, $by, 'cancelled', 'Cancelled research '.$project->number);
    }

    private function assertStatus(ResearchProject $project, array $allowed): void
    {
        if (! in_array($project->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'This project is '.mb_strtolower($project->statusLabel()).'.']);
        }
    }
}
