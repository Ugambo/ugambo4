<?php

namespace App\Services\Planning;

use App\Enums\ActivityStatus;
use App\Enums\DataRequestStatus;
use App\Enums\PlanStatus;
use App\Models\AnnualPlan;
use App\Models\DataRequest;
use App\Models\PlanActivity;
use App\Models\PlanUpdate;
use App\Models\Setting;
use App\Models\User;
use App\Services\Concerns\KeepsUnitTrail;
use App\Support\Attachments;
use App\Support\HrAccess;
use App\Support\PlanningAccess;
use App\Support\ReferenceNumber;
use App\Support\WorkingDays;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Planning, Research & Statistics: the annual plan (drafted by PRS, approved by the EC, reported on by units each
 * quarter) and requests for data (from units, or from outside the Service with approval before release).
 */
class PlanningService
{
    use KeepsUnitTrail;

    protected function logName(): string
    {
        return 'planning';
    }

    // ---------------------------------------------------------------- the annual plan

    public function savePlan(?AnnualPlan $plan, array $data, User $by): AnnualPlan
    {
        if ($plan && ! $plan->isEditable()) {
            throw ValidationException::withMessages(['title' => 'The plan can only be changed while it is a draft or returned.']);
        }
        $plan ??= new AnnualPlan;
        $creating = ! $plan->exists;
        $plan->fill(collect($data)->only($creating ? ['year', 'title', 'summary'] : ['title', 'summary'])->all());
        if ($creating) {
            $plan->status = PlanStatus::Draft;
            $plan->prepared_by = $by->id;
        }
        $plan->save();
        $this->log($plan, $by, $creating ? 'created' : 'updated', ($creating ? 'Started' : 'Updated').' the annual plan for '.$plan->year);

        return $plan;
    }

    public function saveActivity(AnnualPlan $plan, ?PlanActivity $activity, array $data, User $by): PlanActivity
    {
        if (! $plan->isEditable()) {
            throw ValidationException::withMessages(['title' => 'Activities can only be changed while the plan is a draft or returned.']);
        }
        if ((int) $data['ends_quarter'] < (int) $data['starts_quarter']) {
            throw ValidationException::withMessages(['ends_quarter' => 'The last quarter cannot come before the first.']);
        }
        $activity ??= new PlanActivity;
        $activity->fill($data);
        $activity->annual_plan_id = $plan->id;
        $activity->save();

        return $activity;
    }

    public function removeActivity(PlanActivity $activity, User $by): void
    {
        if (! $activity->plan->isEditable()) {
            throw ValidationException::withMessages(['title' => 'Activities can only be removed while the plan is a draft or returned.']);
        }
        $activity->delete();
    }

    public function submitPlan(AnnualPlan $plan, User $by): void
    {
        if (! $plan->isEditable()) {
            throw ValidationException::withMessages(['plan' => 'The plan is not a draft.']);
        }
        if (! $plan->activities()->exists()) {
            throw ValidationException::withMessages(['plan' => 'Add the activities before sending the plan.']);
        }
        $plan->forceFill(['status' => PlanStatus::Submitted, 'submitted_at' => now()])->save();
        $this->log($plan, $by, 'submitted', 'Sent the annual plan for '.$plan->year.' to the Executive Chairman');
        $this->tell([HrAccess::chairman()], $by, 'Annual plan for approval',
            $plan->title.' ('.$plan->activities()->count().' activities) is sent for your approval.', 'planning.plans.show', ['plan' => $plan->id], null);
    }

    public function decidePlan(AnnualPlan $plan, bool $approve, ?string $note, User $by): void
    {
        if ($plan->status !== PlanStatus::Submitted || ! $by->isEc()) {
            throw ValidationException::withMessages(['decision' => 'Only the Executive Chairman decides a plan sent for approval.']);
        }
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['decision_note' => 'Say what is to change.']);
        }
        $plan->forceFill(['status' => $approve ? PlanStatus::Approved : PlanStatus::Returned, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        $this->log($plan, $by, $approve ? 'approved' : 'returned', ($approve ? 'Approved' : 'Returned').' the annual plan for '.$plan->year);
        $tell = PlanningAccess::officers()->push($plan->preparer);
        if ($approve) {
            // Each head of a unit with activities learns what the unit is to do
            $tell = $tell->merge(User::whereIn('id', $plan->activities()->with('directorate')->get()->pluck('directorate.head_user_id')->filter()->unique())->get());
        }
        $this->tell($tell, $by, $approve ? 'Annual plan approved' : 'Annual plan returned',
            $approve ? $plan->title.' is approved. Each unit reports its progress at the end of every quarter.' : $plan->title.': '.$note,
            'planning.plans.show', ['plan' => $plan->id], null);
    }

    /** @param  UploadedFile[]|null  $files */
    public function postUpdate(PlanActivity $activity, array $data, ?array $files, User $by): PlanUpdate
    {
        if (! PlanningAccess::canUpdate($by, $activity)) {
            throw ValidationException::withMessages(['note' => 'Only the head of the unit (or Planning) reports on this activity, once the plan is approved.']);
        }
        $status = ActivityStatus::from($data['status']);
        $progress = $status === ActivityStatus::Done ? 100 : (int) $data['progress'];

        $update = DB::transaction(function () use ($activity, $data, $status, $progress, $files, $by) {
            $u = new PlanUpdate(['quarter' => (int) $data['quarter'], 'progress' => $progress, 'status' => $status, 'note' => $data['note']]);
            $u->plan_activity_id = $activity->id;
            $u->user_id = $by->id;
            $u->save();
            Attachments::storeMany($files, $u, $by, 'evidence');
            $activity->forceFill(['status' => $status, 'progress' => $progress, 'last_update_at' => now()])->save();

            return $u;
        });
        activity('planning')->causedBy($by)->performedOn($activity)->event('progress')
            ->withProperties(['ip' => request()?->ip()])->log('Q'.$update->quarter.' progress on "'.$activity->title.'": '.$status->label().', '.$progress.'%');

        return $update;
    }

    // ---------------------------------------------------------------- requests for data

    /** A unit asks for data, or PRS logs a request from outside the Service (from its letter). @param  UploadedFile[]|null  $files */
    public function request(array $data, ?array $files, User $by): DataRequest
    {
        $external = ($data['source'] ?? 'internal') === 'external';
        $request = DB::transaction(function () use ($data, $external, $files, $by) {
            $r = new DataRequest(collect($data)->only(array_merge(['subject', 'details', 'purpose', 'needed_by'], $external ? ['requester_name', 'organisation', 'contact'] : []))->all());
            $r->source = $external ? 'external' : 'internal';
            $r->number = ReferenceNumber::dataRequest();
            $r->requested_by = $external ? null : $by->id;
            $r->directorate_id = $external ? null : $by->directorate_id;
            $r->needed_by ??= WorkingDays::add(today(), (int) Setting::get('data_request_days', 5));
            $r->status = DataRequestStatus::New;
            $r->logged_by = $by->id;
            $r->save();
            Attachments::storeMany($files, $r, $by, 'request');
            $this->event($r, $by, $external ? 'Request received from '.$r->from().'; logged by '.$by->name.'.' : 'Asked for by '.$by->name.'.');

            return $r;
        });
        $this->log($request, $by, 'requested', 'Request for data: '.$request->subject);
        $this->tell(PlanningAccess::officers(), $by, 'New request for data', $request->from().': '.$request->subject.' (by '.$request->needed_by->format('j M Y').').',
            'planning.requests.show', ['dataRequest' => $request->id], $request->number);

        return $request;
    }

    public function assign(DataRequest $request, User $officer, User $by): void
    {
        $this->open($request, 'assigned_to');
        if (! PlanningAccess::isOfficer($officer)) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose an officer of Planning, Research & Statistics.']);
        }
        $request->forceFill(['assigned_to' => $officer->id, 'status' => in_array($request->status, [DataRequestStatus::New], true) ? DataRequestStatus::InProgress : $request->status])->save();
        $this->event($request, $by, 'Prepared by '.$officer->name.'.');
        $this->tell([$officer, $request->requester], $by, 'Request for data taken up', $officer->name.' prepares "'.$request->subject.'".',
            'planning.requests.show', ['dataRequest' => $request->id], $request->number);
    }

    /** External requests: the data prepared goes for approval before it is released. */
    public function submitForApproval(DataRequest $request, ?string $note, User $by): void
    {
        $this->open($request, 'request');
        if (! $request->isExternal() || ! in_array($request->status, [DataRequestStatus::New, DataRequestStatus::InProgress], true)) {
            throw ValidationException::withMessages(['request' => 'Only a request from outside the Service, being prepared, goes for approval.']);
        }
        $approver = PlanningAccess::releaseApproverFor($request->assignee ?? $by);
        $request->forceFill(['status' => DataRequestStatus::AwaitingApproval, 'approver_id' => $approver?->id])->save();
        $this->event($request, $by, 'Sent to '.($approver?->name ?? 'the approver').' for approval to release.'.($note ? ' '.$note : ''));
        $this->tell([$approver], $by, 'Data to release: your approval', $request->from().': '.$request->subject.'.',
            'planning.requests.show', ['dataRequest' => $request->id], $request->number);
    }

    public function decide(DataRequest $request, bool $approve, ?string $note, User $by): void
    {
        if (! PlanningAccess::canApprove($by, $request)) {
            throw ValidationException::withMessages(['decision' => 'This request is not waiting for your approval.']);
        }
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Say why the data is not to be released.']);
        }
        $request->forceFill($approve ? ['status' => DataRequestStatus::Approved, 'approved_at' => now()] : ['status' => DataRequestStatus::InProgress])->save();
        $this->event($request, $by, ($approve ? 'Release approved.' : 'Release not approved.').($note ? ' '.$note : ''));
        $this->tell([$request->assignee, ...PlanningAccess::officers()], $by, $approve ? 'Data release approved' : 'Data release not approved',
            $request->subject.($note ? ': '.$note : '.'), 'planning.requests.show', ['dataRequest' => $request->id], $request->number);
    }

    /** The data is sent (the files are kept on the request). @param  UploadedFile[]|null  $files */
    public function send(DataRequest $request, string $response, ?array $files, User $by): void
    {
        $this->open($request, 'response');
        if ($request->isExternal() && $request->status !== DataRequestStatus::Approved) {
            throw ValidationException::withMessages(['response' => 'Data for a body outside the Service is sent only once its release is approved.']);
        }
        DB::transaction(function () use ($request, $response, $files, $by) {
            $request->forceFill(['status' => DataRequestStatus::Sent, 'response' => $response, 'closed_at' => now(), 'assigned_to' => $request->assigned_to ?? $by->id])->save();
            Attachments::storeMany($files, $request, $by, 'data');
            $this->event($request, $by, 'Data sent.');
        });
        $this->log($request, $by, 'sent', 'Sent the data asked for in '.$request->number);
        $this->tell([$request->requester], $by, 'The data you asked for', $request->subject.': '.$response, 'planning.requests.show', ['dataRequest' => $request->id], $request->number);
    }

    public function decline(DataRequest $request, string $reason, User $by): void
    {
        $this->open($request, 'response');
        $request->forceFill(['status' => DataRequestStatus::Declined, 'response' => $reason, 'closed_at' => now()])->save();
        $this->event($request, $by, 'Declined: '.$reason);
        $this->log($request, $by, 'declined', 'Declined the request for data '.$request->number);
        $this->tell([$request->requester], $by, 'Request for data declined', $request->subject.': '.$reason, 'planning.requests.show', ['dataRequest' => $request->id], $request->number);
    }

    private function open(DataRequest $request, string $field): void
    {
        if (! $request->isOpen()) {
            throw ValidationException::withMessages([$field => 'This request is already closed.']);
        }
    }
}
