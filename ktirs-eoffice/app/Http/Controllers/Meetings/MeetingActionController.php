<?php

namespace App\Http\Controllers\Meetings;

use App\Enums\MeetingStatus;
use App\Http\Controllers\Controller;
use App\Models\Committee;
use App\Models\MeetingAction;
use App\Services\Meetings\MeetingService;
use App\Support\MeetingAccess;
use App\Support\UserOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Action points from approved minutes: one's own, and those of the committees one sits on. */
class MeetingActionController extends Controller
{
    public function __construct(private MeetingService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'status' => ['nullable', 'in:mine,open,overdue,done,all'], 'committee' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'mine';
        $actions = MeetingAccess::scopeActions(MeetingAction::query(), $user)->with('owner', 'meeting.committee', 'item')
            ->when($status === 'mine', fn ($q) => $q->where('owner_id', $user->id)->open())
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status === 'done', fn ($q) => $q->where('status', MeetingAction::DONE))
            ->when($filters['committee'] ?? null, fn ($q, $c) => $q->whereHas('meeting', fn ($m) => $m->where('committee_id', $c)))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('description', 'like', "%{$t}%")
                ->orWhereHas('owner', fn ($o) => $o->where('name', 'like', "%{$t}%"))))
            ->orderByRaw("case status when 'open' then 0 else 1 end")->orderBy('due_on')->paginate(30)->withQueryString();

        return view('meetings.actions.index', [
            'actions' => $actions, 'filters' => ['status' => $status] + $filters,
            'committees' => MeetingAccess::scopeCommittees(Committee::query(), $user)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, MeetingAction $action): View
    {
        $user = $request->user();
        abort_unless(MeetingAccess::canSeeAction($user, $action) && $action->meeting->status === MeetingStatus::Approved, 403);
        $action->load('owner', 'meeting.committee', 'item', 'updates.user');
        $runs = MeetingAccess::runs($user, $action->meeting);

        return view('meetings.actions.show', [
            'action' => $action, 'runs' => $runs, 'isOwner' => $action->owner_id === $user->id,
            'seesMeeting' => MeetingAccess::canSeeMeeting($user, $action->meeting), 'userOptions' => $runs ? UserOptions::active() : [],
        ]);
    }

    public function progress(Request $request, MeetingAction $action): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $this->service->progress($action, $data['body'], $request->user());

        return back()->with('status', 'Progress recorded.');
    }

    public function done(Request $request, MeetingAction $action): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']], ['note.required' => 'Say what was done.']);
        $this->service->done($action, $data['note'], $request->user());

        return back()->with('status', 'Marked as done. The secretary and the chair have been told.');
    }

    public function reopen(Request $request, MeetingAction $action): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000'], 'due_on' => ['nullable', 'date', 'after_or_equal:today']]);
        $this->service->reopen($action, $data['reason'], $data['due_on'] ?? null, $request->user());

        return back()->with('status', 'Reopened. The owner has been told.');
    }

    public function reassign(Request $request, MeetingAction $action): RedirectResponse
    {
        $data = $request->validate([
            'owner_id' => ['required', 'integer', 'exists:users,id'], 'due_on' => ['required', 'date', 'after_or_equal:today'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->reassign($action, (int) $data['owner_id'], $data['due_on'], $data['note'] ?? null, $request->user());

        return back()->with('status', 'Saved.');
    }
}
