<?php

namespace App\Services\PublicRelations;

use App\Enums\CoverageTone;
use App\Enums\PrCampaignStatus;
use App\Enums\PressReleaseStatus;
use App\Enums\PrRequestStatus;
use App\Models\MediaCoverage;
use App\Models\PrCalendarItem;
use App\Models\PrCampaign;
use App\Models\PressRelease;
use App\Models\PrRequest;
use App\Models\User;
use App\Services\Concerns\KeepsUnitTrail;
use App\Support\Attachments;
use App\Support\HrAccess;
use App\Support\HtmlBody;
use App\Support\PrAccess;
use App\Support\ReferenceNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Public Relations' work: requests from units, press releases (draft, approval, issue, withdrawal), publicity
 * campaigns (plan, approval by the EC, report), the publication calendar and media coverage.
 */
class PrService
{
    use KeepsUnitTrail;

    protected function logName(): string
    {
        return 'public_relations';
    }

    // ---------------------------------------------------------------- requests from units

    public function request(array $data, User $by): PrRequest
    {
        $request = DB::transaction(function () use ($data, $by) {
            $r = new PrRequest(collect($data)->only(['kind', 'subject', 'details', 'needed_by'])->all());
            $r->number = ReferenceNumber::publicRelations('PRQ');
            $r->directorate_id = $by->directorate_id;
            $r->requested_by = $by->id;
            $r->status = PrRequestStatus::New;
            $r->save();
            $this->event($r, $by, 'Asked for: '.$r->kind->label().'.');

            return $r;
        });
        $this->log($request, $by, 'requested', 'Asked Public Relations: '.$request->subject);
        $this->tell(PrAccess::officers(), $by, 'New request to Public Relations',
            "{$by->name} asks for ".mb_strtolower($request->kind->label()).": {$request->subject}".($request->needed_by ? ' (needed by '.$request->needed_by->format('j M Y').')' : '').'.',
            'pr.requests.show', ['prRequest' => $request->id], $request->number);

        return $request;
    }

    public function takeUp(PrRequest $request, User $handler, User $by): void
    {
        if (! $request->isOpen()) {
            throw ValidationException::withMessages(['handled_by' => 'This request is already closed.']);
        }
        if (! PrAccess::isOfficer($handler)) {
            throw ValidationException::withMessages(['handled_by' => 'Choose an officer of Public Relations.']);
        }
        $request->forceFill(['status' => PrRequestStatus::Accepted, 'handled_by' => $handler->id])->save();
        $this->event($request, $by, 'Taken up; handled by '.$handler->name.'.');
        $this->tell([$request->requester, $handler], $by, 'Public Relations has taken up your request',
            "{$handler->name} handles \"{$request->subject}\".", 'pr.requests.show', ['prRequest' => $request->id], $request->number);
    }

    public function decline(PrRequest $request, string $note, User $by): void
    {
        $this->close($request, PrRequestStatus::Declined, $note, $by);
    }

    public function complete(PrRequest $request, ?string $note, User $by): void
    {
        $this->close($request, PrRequestStatus::Done, $note, $by);
    }

    private function close(PrRequest $request, PrRequestStatus $status, ?string $note, User $by): void
    {
        if (! $request->isOpen()) {
            throw ValidationException::withMessages(['response' => 'This request is already closed.']);
        }
        $request->forceFill(['status' => $status, 'response' => $note, 'closed_at' => now(), 'handled_by' => $request->handled_by ?? $by->id])->save();
        $this->event($request, $by, $status->label().($note ? ': '.$note : '.'));
        $this->tell([$request->requester], $by, $status === PrRequestStatus::Done ? 'Your request to Public Relations is done' : 'Your request to Public Relations was declined',
            $request->subject.($note ? ': '.$note : '.'), 'pr.requests.show', ['prRequest' => $request->id], $request->number);
    }

    /** Links a request to the press release or campaign that answers it. */
    private function link(?PrRequest $request, array $link, User $by, string $what): void
    {
        if (! $request || ! $request->isOpen()) {
            return;
        }
        $request->forceFill($link + ['status' => PrRequestStatus::Accepted, 'handled_by' => $request->handled_by ?? $by->id])->save();
        $this->event($request, $by, $what);
    }

    /** Closes the open requests answered by a release or campaign that is now out or done. */
    private function closeLinked(iterable $requests, User $by, string $note): void
    {
        foreach ($requests as $request) {
            if ($request->isOpen()) {
                $this->close($request, PrRequestStatus::Done, $note, $by);
            }
        }
    }

    // ---------------------------------------------------------------- press releases

    public function draftRelease(array $data, User $by, ?PrRequest $from = null): PressRelease
    {
        return DB::transaction(function () use ($data, $by, $from) {
            $release = new PressRelease(['title' => $data['title'], 'body' => HtmlBody::clean($data['body']),
                'embargo_until' => $data['embargo_until'] ?? null, 'campaign_id' => $data['campaign_id'] ?? null]);
            $release->number = ReferenceNumber::publicRelations('PR');
            $release->drafted_by = $by->id;
            $release->status = PressReleaseStatus::Draft;
            $release->save();
            $this->event($release, $by, 'Drafted.');
            $this->link($from, ['press_release_id' => $release->id], $by, 'Press release '.$release->number.' being drafted.');
            $this->log($release, $by, 'drafted', 'Drafted press release: '.$release->title);

            return $release;
        });
    }

    public function updateRelease(PressRelease $release, array $data, User $by): void
    {
        if (! $release->isEditable()) {
            throw ValidationException::withMessages(['title' => 'Only a draft, or a release returned for changes, can be edited.']);
        }
        $release->fill(['title' => $data['title'], 'body' => HtmlBody::clean($data['body']),
            'embargo_until' => $data['embargo_until'] ?? null, 'campaign_id' => $data['campaign_id'] ?? null])->save();
        $this->event($release, $by, 'Edited.');
    }

    public function submitRelease(PressRelease $release, User $by): void
    {
        if (! $release->isEditable()) {
            throw ValidationException::withMessages(['release' => 'This release has already been sent for approval.']);
        }
        $approver = PrAccess::approverFor($by);
        if (! $approver) {
            throw ValidationException::withMessages(['release' => 'Nobody is recorded to approve press releases (the Executive Chairman). Ask the administrator.']);
        }
        $release->forceFill(['status' => PressReleaseStatus::Submitted, 'submitted_at' => now(), 'approver_id' => $approver->id,
            'decided_at' => null, 'decision_note' => null])->save();
        $this->event($release, $by, 'Sent to '.$approver->name.' for approval.');
        $this->tell([$approver], $by, 'Press release to approve', "\"{$release->title}\", drafted by {$release->drafter?->name}.",
            'pr.releases.show', ['release' => $release->id], $release->number);
    }

    public function decideRelease(PressRelease $release, bool $approve, ?string $note, User $by): void
    {
        if (! PrAccess::canDecide($by, $release)) {
            throw ValidationException::withMessages(['decision' => 'This release is not waiting for your approval.']);
        }
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Say what should change.']);
        }
        $release->forceFill(['status' => $approve ? PressReleaseStatus::Approved : PressReleaseStatus::Returned,
            'decided_at' => now(), 'decision_note' => $note])->save();
        $this->event($release, $by, ($approve ? 'Approved for issue' : 'Returned for changes').($note ? ': '.$note : '.'));
        $this->log($release, $by, $approve ? 'approved' : 'returned', ($approve ? 'Approved' : 'Returned').' press release '.$release->number);
        $this->tell([$release->drafter, PrAccess::head()], $by, $approve ? 'Press release approved' : 'Press release returned for changes',
            "\"{$release->title}\"".($note ? ": {$note}" : '.').($approve ? ' It can now be issued to the media.' : ''),
            'pr.releases.show', ['release' => $release->id], $release->number);
    }

    /** @param string[] $outlets */
    public function issueRelease(PressRelease $release, array $outlets, ?Carbon $embargo, User $by): void
    {
        if ($release->status !== PressReleaseStatus::Approved) {
            throw ValidationException::withMessages(['outlets' => 'Only an approved release can be issued.']);
        }
        DB::transaction(function () use ($release, $outlets, $embargo, $by) {
            $release->forceFill(['status' => PressReleaseStatus::Issued, 'issued_at' => now(), 'issued_by' => $by->id,
                'signed_by' => PrAccess::head()?->id ?? $by->id, 'outlets' => array_values($outlets), 'embargo_until' => $embargo])->save();
            $this->event($release, $by, 'Issued'.($outlets ? ' to '.implode(', ', $outlets) : '').($embargo ? '; embargoed until '.$embargo->format('j M Y, H:i') : '').'.');
            $this->closeLinked($release->requests()->get(), $by, 'Press release '.$release->number.' issued.');
        });
        $this->log($release, $by, 'issued', 'Issued press release '.$release->number);
        $this->tell(array_filter([HrAccess::chairman(), $release->drafter]), $by, 'Press release issued', "\"{$release->title}\" went out to the media.",
            'pr.releases.show', ['release' => $release->id], $release->number);
    }

    public function withdrawRelease(PressRelease $release, string $note, User $by): void
    {
        if ($release->status !== PressReleaseStatus::Issued) {
            throw ValidationException::withMessages(['note' => 'Only an issued release can be withdrawn.']);
        }
        $release->forceFill(['status' => PressReleaseStatus::Withdrawn, 'withdrawn_at' => now(), 'withdraw_note' => $note])->save();
        $this->event($release, $by, 'Withdrawn: '.$note);
        $this->log($release, $by, 'withdrawn', 'Withdrew press release '.$release->number);
        $this->tell(array_filter([HrAccess::chairman(), PrAccess::head()]), $by, 'Press release withdrawn', "\"{$release->title}\": {$note}",
            'pr.releases.show', ['release' => $release->id], $release->number);
    }

    // ---------------------------------------------------------------- campaigns

    public function createCampaign(array $data, User $by, ?PrRequest $from = null): PrCampaign
    {
        return DB::transaction(function () use ($data, $by, $from) {
            $campaign = new PrCampaign($this->campaignFields($data));
            $campaign->number = ReferenceNumber::publicRelations('CMP');
            $campaign->created_by = $by->id;
            $campaign->status = PrCampaignStatus::Draft;
            $campaign->save();
            $this->event($campaign, $by, 'Planned.');
            $this->link($from, ['campaign_id' => $campaign->id], $by, 'Campaign '.$campaign->number.' being planned.');
            $this->log($campaign, $by, 'created', 'Planned campaign: '.$campaign->title);

            return $campaign;
        });
    }

    public function updateCampaign(PrCampaign $campaign, array $data, User $by): void
    {
        if (! $campaign->isEditable()) {
            throw ValidationException::withMessages(['title' => 'Only a draft, or a campaign returned for changes, can be edited.']);
        }
        $campaign->fill($this->campaignFields($data))->save();
        $this->event($campaign, $by, 'Edited.');
    }

    private function campaignFields(array $data): array
    {
        return collect($data)->only(['title', 'objective', 'audience', 'channels', 'starts_on', 'ends_on', 'budget'])->all();
    }

    public function submitCampaign(PrCampaign $campaign, User $by): void
    {
        if (! $campaign->isEditable()) {
            throw ValidationException::withMessages(['campaign' => 'This campaign has already been sent for approval.']);
        }
        $ec = HrAccess::chairman();
        if (! $ec) {
            throw ValidationException::withMessages(['campaign' => 'No Executive Chairman is recorded to approve it.']);
        }
        $campaign->forceFill(['status' => PrCampaignStatus::Submitted, 'submitted_at' => now(), 'decided_at' => null, 'decision_note' => null])->save();
        $this->event($campaign, $by, 'Sent to the Executive Chairman for approval.');
        $this->tell([$ec], $by, 'Publicity campaign to approve', "\"{$campaign->title}\", {$campaign->starts_on->format('j M')} to {$campaign->ends_on->format('j M Y')}"
            .($campaign->budget ? ', estimated ₦'.number_format((float) $campaign->budget, 2) : '').'.', 'pr.campaigns.show', ['campaign' => $campaign->id], $campaign->number);
    }

    public function decideCampaign(PrCampaign $campaign, bool $approve, ?string $note, User $by): void
    {
        if ($campaign->status !== PrCampaignStatus::Submitted || ! $by->isEc()) {
            throw ValidationException::withMessages(['decision' => 'This campaign is not waiting for your approval.']);
        }
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Say what should change.']);
        }
        $campaign->forceFill(['status' => $approve ? PrCampaignStatus::Approved : PrCampaignStatus::Returned,
            'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        $this->event($campaign, $by, ($approve ? 'Approved' : 'Returned for changes').($note ? ': '.$note : '.'));
        $this->log($campaign, $by, $approve ? 'approved' : 'returned', ($approve ? 'Approved' : 'Returned').' campaign '.$campaign->number);
        $this->tell([$campaign->creator, PrAccess::head()], $by, $approve ? 'Campaign approved' : 'Campaign returned for changes',
            "\"{$campaign->title}\"".($note ? ": {$note}" : '.'), 'pr.campaigns.show', ['campaign' => $campaign->id], $campaign->number);
    }

    public function completeCampaign(PrCampaign $campaign, string $report, ?string $reach, User $by): void
    {
        if ($campaign->status !== PrCampaignStatus::Approved) {
            throw ValidationException::withMessages(['report' => 'Only an approved campaign can be reported on.']);
        }
        DB::transaction(function () use ($campaign, $report, $reach, $by) {
            $campaign->forceFill(['status' => PrCampaignStatus::Completed, 'report' => $report, 'reach' => $reach, 'completed_at' => now()])->save();
            $this->event($campaign, $by, 'Completed; report written.');
            $this->closeLinked(PrRequest::where('campaign_id', $campaign->id)->get(), $by, 'Campaign '.$campaign->number.' completed.');
        });
        $this->tell(array_filter([HrAccess::chairman()]), $by, 'Campaign report', "\"{$campaign->title}\" is completed; its report is ready to read.",
            'pr.campaigns.show', ['campaign' => $campaign->id], $campaign->number);
    }

    public function cancelCampaign(PrCampaign $campaign, string $note, User $by): void
    {
        if (in_array($campaign->status, [PrCampaignStatus::Completed, PrCampaignStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['note' => 'This campaign is already closed.']);
        }
        DB::transaction(function () use ($campaign, $note, $by) {
            $campaign->forceFill(['status' => PrCampaignStatus::Cancelled, 'decision_note' => $note])->save();
            $campaign->items()->where('status', 'planned')->update(['status' => 'cancelled', 'outcome' => 'Campaign cancelled']);
            $this->event($campaign, $by, 'Cancelled: '.$note);
        });
    }

    // ---------------------------------------------------------------- publication calendar

    public function addItem(array $data, User $by): PrCalendarItem
    {
        $item = new PrCalendarItem($data);
        $item->created_by = $by->id;
        $item->status = 'planned';
        $item->save();
        if ($item->assignee && $item->assigned_to !== $by->id) {
            $this->tell([$item->assignee], $by, 'On the publication calendar for you', $item->happens_on->format('D j M Y').($item->time ? ' at '.$item->time : '').": {$item->title}",
                'pr.calendar.index', ['month' => $item->happens_on->format('Y-m')], null);
        }

        return $item;
    }

    public function updateItem(PrCalendarItem $item, array $data): void
    {
        $item->fill($data)->save();
    }

    public function recordItem(PrCalendarItem $item, string $status, ?string $outcome): void
    {
        $item->forceFill(['status' => $status, 'outcome' => $outcome])->save();
    }

    // ---------------------------------------------------------------- media coverage

    /** @param UploadedFile[] $files */
    public function recordCoverage(array $data, bool $needsResponse, array $files, User $by): MediaCoverage
    {
        $coverage = DB::transaction(function () use ($data, $needsResponse, $files, $by) {
            $c = new MediaCoverage($data);
            $c->recorded_by = $by->id;
            $c->response_status = $needsResponse ? 'needed' : null;
            $c->save();
            Attachments::storeMany($files, $c, $by, 'clipping');
            $this->event($c, $by, 'Recorded ('.mb_strtolower($c->tone->label()).')'.($needsResponse ? '; a response is needed.' : '.'));

            return $c;
        });
        if ($coverage->tone === CoverageTone::Negative || $needsResponse) {
            $this->tell(array_filter([PrAccess::head(), HrAccess::chairman()]), $by, $coverage->tone === CoverageTone::Negative ? 'Negative media coverage' : 'Media coverage needs a response',
                "{$coverage->outlet}, {$coverage->published_on->format('j M Y')}: {$coverage->headline}", 'pr.coverage.show', ['coverage' => $coverage->id], null);
        }

        return $coverage;
    }

    public function updateCoverage(MediaCoverage $coverage, array $data, bool $needsResponse, User $by): void
    {
        $coverage->fill($data);
        if ($needsResponse && $coverage->response_status === null) {
            $coverage->response_status = 'needed';
        } elseif (! $needsResponse && $coverage->response_status === 'needed') {
            $coverage->response_status = null;
        }
        $coverage->save();
        $this->event($coverage, $by, 'Edited.');
    }

    public function respond(MediaCoverage $coverage, string $note, User $by): void
    {
        if (! $coverage->needsResponse()) {
            throw ValidationException::withMessages(['response_note' => 'No response is waiting on this story.']);
        }
        $coverage->forceFill(['response_status' => 'done', 'response_note' => $note, 'responded_by' => $by->id, 'responded_at' => now()])->save();
        $this->event($coverage, $by, 'Response made: '.$note);
    }
}
