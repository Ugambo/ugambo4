<?php

namespace App\Http\Controllers\Meetings;

use App\Enums\MeetingStatus;
use App\Http\Controllers\Controller;
use App\Models\AgendaItem;
use App\Models\Attachment;
use App\Models\Committee;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\MeetingAttendee;
use App\Services\Meetings\MeetingPdf;
use App\Services\Meetings\MeetingService;
use App\Support\Attachments;
use App\Support\MeetingAccess;
use App\Support\UserOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Response;

/** Meetings: the list, calling one, the agenda and its papers, attendance, minutes and their approval. */
class MeetingController extends Controller
{
    public function __construct(private MeetingService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'status' => ['nullable', 'in:upcoming,minutes,past,all'], 'committee' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'upcoming';
        $meetings = MeetingAccess::scopeMeetings(Meeting::query(), $user)->with('committee', 'chairman')
            ->when($status === 'upcoming', fn ($q) => $q->upcoming()->orderBy('starts_at'))
            ->when($status === 'minutes', fn ($q) => $q->whereIn('status', [MeetingStatus::Held->value, MeetingStatus::WithChair->value])->orderBy('starts_at'))
            ->when($status === 'past', fn ($q) => $q->where('starts_at', '<', now()->startOfDay())->orderByDesc('starts_at'))
            ->when($status === 'all', fn ($q) => $q->orderByDesc('starts_at'))
            ->when($filters['committee'] ?? null, fn ($q, $c) => $q->where('committee_id', $c))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")
                ->orWhereHas('allItems', fn ($i) => $i->where('title', 'like', "%{$t}%")->orWhere('minutes', 'like', "%{$t}%")->orWhere('decision', 'like', "%{$t}%"))))
            ->paginate(25)->withQueryString();

        return view('meetings.index', [
            'meetings' => $meetings, 'filters' => ['status' => $status] + $filters,
            'committees' => MeetingAccess::scopeCommittees(Committee::query(), $user)->orderBy('name')->get(['id', 'name']),
            'canCall' => Committee::active()->where(fn ($q) => $q->where('chair_id', $user->id)->orWhere('secretary_id', $user->id))->exists(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $committees = Committee::active()->where(fn ($q) => $q->where('chair_id', $user->id)->orWhere('secretary_id', $user->id))->orderBy('name')->get();
        abort_if($committees->isEmpty(), 403);

        return view('meetings.form', ['meeting' => new Meeting(['committee_id' => $request->integer('committee') ?: $committees->first()->id]), 'committees' => $committees]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request) + $request->validate(['committee_id' => ['required', 'integer', 'exists:committees,id']]);
        $meeting = $this->service->create(Committee::findOrFail($data['committee_id']), $data, $request->user());

        return redirect()->route('meetings.show', $meeting)->with('status', 'Meeting '.$meeting->number.' prepared. Set the agenda, then send the notice.');
    }

    public function show(Request $request, Meeting $meeting): View
    {
        $user = $request->user();
        abort_unless(MeetingAccess::canSeeMeeting($user, $meeting), 403);
        $meeting->load('committee.chair', 'committee.secretary', 'committee.file', 'chairman', 'approver', 'fileItem.file', 'attendees.user',
            'allItems.presenter', 'allItems.proposer', 'allItems.attachments', 'allItems.actions.owner', 'actions.owner');
        $runs = MeetingAccess::runs($user, $meeting);
        $arising = collect();
        if (! in_array($meeting->status, [MeetingStatus::Approved, MeetingStatus::Cancelled], true)) {
            $arising = MeetingAction::live()->open()->with('owner', 'meeting')
                ->whereHas('meeting', fn ($m) => $m->where('committee_id', $meeting->committee_id)->where('starts_at', '<', $meeting->starts_at))
                ->orderBy('due_on')->get();
        }

        return view('meetings.show', [
            'meeting' => $meeting, 'runs' => $runs, 'chairs' => MeetingAccess::chairs($user, $meeting),
            'items' => $meeting->allItems->where('status', AgendaItem::ACCEPTED)->values(),
            'proposals' => $meeting->allItems->where('status', AgendaItem::PROPOSED)->filter(fn ($i) => $runs || $i->proposed_by === $user->id)->values(),
            'declined' => $meeting->allItems->where('status', AgendaItem::DECLINED)->filter(fn ($i) => $runs || $i->proposed_by === $user->id)->values(),
            'arising' => $arising, 'userOptions' => $runs ? UserOptions::active() : [],
            'canPropose' => ! $runs && in_array($meeting->status, [MeetingStatus::Draft, MeetingStatus::Called], true) && ! $meeting->hasStarted(),
            'defaultDue' => MeetingService::defaultDue($meeting)->toDateString(),
            'attendance' => MeetingAttendee::ATTENDANCE,
            'history' => $runs || MeetingAccess::seesAll($user)
                ? Activity::where('subject_type', $meeting->getMorphClass())->where('subject_id', $meeting->id)->with('causer')->latest('id')->limit(50)->get()
                : collect(),
        ]);
    }

    public function edit(Request $request, Meeting $meeting): View
    {
        abort_unless(MeetingAccess::runs($request->user(), $meeting), 403);

        return view('meetings.form', ['meeting' => $meeting, 'committees' => collect([$meeting->committee])]);
    }

    public function update(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->service->update($meeting, $this->validated($request), $request->user());

        return redirect()->route('meetings.show', $meeting)->with('status', 'Meeting saved.');
    }

    public function notice(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->service->sendNotice($meeting, $request->user());

        return back()->with('status', 'Notice sent to everyone on the list.');
    }

    public function cancel(Request $request, Meeting $meeting): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:1000']]);
        $this->service->cancel($meeting, $data['cancel_reason'], $request->user());

        return back()->with('status', 'Meeting cancelled.');
    }

    public function held(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->service->markHeld($meeting, $request->user());

        return back()->with('status', 'Recorded as held. Record who attended, then the minutes.');
    }

    public function attendance(Request $request, Meeting $meeting): RedirectResponse
    {
        $data = $request->validate([
            'attendance' => ['nullable', 'array'], 'attendance.*' => ['nullable', Rule::in(array_keys(MeetingAttendee::ATTENDANCE))],
            'chaired_by' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $this->service->recordAttendance($meeting, $data['attendance'] ?? [], isset($data['chaired_by']) ? (int) $data['chaired_by'] : null, $request->user());

        return back()->with('status', 'Attendance saved.');
    }

    public function invite(Request $request, Meeting $meeting): RedirectResponse
    {
        $data = $request->validate(['user_ids' => ['required', 'array'], 'user_ids.*' => ['integer', 'exists:users,id']]);
        $n = $this->service->invite($meeting, $data['user_ids'], $request->user());

        return back()->with('status', $n ? $n.' added to the list.' : 'They are already on the list.');
    }

    public function minutes(Request $request, Meeting $meeting): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['nullable', 'array'], 'items.*.minutes' => ['nullable', 'string', 'max:20000'], 'items.*.decision' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->service->saveMinutes($meeting, $data['items'] ?? [], $request->user());

        return back()->with('status', 'Minutes saved.');
    }

    public function send(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->service->sendMinutes($meeting, $request->user());

        return back()->with('status', 'Minutes sent to '.$meeting->fresh('chairman')->chairman->name.' for approval.');
    }

    public function returnMinutes(Request $request, Meeting $meeting): RedirectResponse
    {
        $data = $request->validate(['return_note' => ['required', 'string', 'max:2000']]);
        $this->service->returnMinutes($meeting, $data['return_note'], $request->user());

        return back()->with('status', 'Minutes returned to the secretary.');
    }

    public function approve(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->service->approveMinutes($meeting, $request->user());

        return back()->with('status', 'Minutes approved'.($meeting->fresh()->file_item_id ? ' and filed' : '').'. Everyone on the list and the owners of the action points have been told.');
    }

    // ---- Agenda ----

    public function storeItem(Request $request, Meeting $meeting): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'brief' => ['nullable', 'string', 'max:5000'], 'presenter_id' => ['nullable', 'integer', 'exists:users,id'],
        ] + Attachments::rules('papers'), Attachments::messages('papers'));
        $item = $this->service->addItem($meeting, $data, $request->file('papers'), $request->user());

        return back()->with('status', $item->status === AgendaItem::PROPOSED ? 'Item proposed. The secretary has been told.' : 'Item added to the agenda.');
    }

    public function updateItem(Request $request, Meeting $meeting, AgendaItem $item): RedirectResponse
    {
        abort_unless($item->meeting_id === $meeting->id, 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'brief' => ['nullable', 'string', 'max:5000'], 'presenter_id' => ['nullable', 'integer', 'exists:users,id'],
            'position' => ['nullable', 'integer', 'min:1', 'max:998'],
        ]);
        $this->service->updateItem($item, $data, $request->user());

        return back()->with('status', 'Item saved.');
    }

    public function decideItem(Request $request, Meeting $meeting, AgendaItem $item): RedirectResponse
    {
        abort_unless($item->meeting_id === $meeting->id, 404);
        $data = $request->validate(['decision' => ['required', 'in:accept,decline'], 'decline_reason' => ['nullable', 'string', 'max:1000']]);
        $this->service->decideItem($item, $data['decision'] === 'accept', $data['decline_reason'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'accept' ? 'Put on the agenda.' : 'Left off the agenda.');
    }

    public function destroyItem(Request $request, Meeting $meeting, AgendaItem $item): RedirectResponse
    {
        abort_unless($item->meeting_id === $meeting->id, 404);
        $this->service->removeItem($item, $request->user());

        return back()->with('status', 'Item taken off the agenda.');
    }

    public function itemPapers(Request $request, Meeting $meeting, AgendaItem $item): RedirectResponse
    {
        abort_unless($item->meeting_id === $meeting->id, 404);
        $request->validate(['papers' => ['required', 'array', 'max:'.Attachments::MAX_FILES], 'papers.*' => Attachments::rules('papers')['papers.*']], Attachments::messages('papers'));
        $this->service->addPapers($item, $request->file('papers'), $request->user());

        return back()->with('status', 'Papers added.');
    }

    public function attachment(Request $request, Meeting $meeting, AgendaItem $item, Attachment $attachment): Response
    {
        $user = $request->user();
        abort_unless($item->meeting_id === $meeting->id && MeetingAccess::canSeeMeeting($user, $meeting), 403);
        abort_unless($attachment->attachable_type === $item->getMorphClass() && (int) $attachment->attachable_id === $item->id, 404);
        abort_if($item->status !== AgendaItem::ACCEPTED && ! MeetingAccess::runs($user, $meeting) && $item->proposed_by !== $user->id, 403);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('meetings')->causedBy($user)->performedOn($meeting)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper for '.$meeting->number);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // ---- Action points recorded with the minutes ----

    public function storeAction(Request $request, Meeting $meeting): RedirectResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'max:2000'], 'owner_id' => ['required', 'integer', 'exists:users,id'],
            'due_on' => ['required', 'date', 'after_or_equal:'.$meeting->starts_at->toDateString()], 'agenda_item_id' => ['nullable', 'integer'],
        ], ['owner_id.required' => 'Choose who does it.']);
        $this->service->addAction($meeting, $data, $request->user());

        return back()->with('status', 'Action point recorded. Its owner is told when the minutes are approved.');
    }

    public function destroyAction(Request $request, Meeting $meeting, MeetingAction $action): RedirectResponse
    {
        abort_unless($action->meeting_id === $meeting->id, 404);
        $this->service->removeAction($action, $request->user());

        return back()->with('status', 'Action point removed.');
    }

    // ---- PDFs ----

    public function noticePdf(Request $request, Meeting $meeting, MeetingPdf $pdf): Response
    {
        abort_unless(MeetingAccess::canSeeMeeting($request->user(), $meeting), 403);

        return $pdf->notice($meeting);
    }

    public function minutesPdf(Request $request, Meeting $meeting, MeetingPdf $pdf): Response
    {
        $user = $request->user();
        abort_unless(MeetingAccess::canSeeMeeting($user, $meeting), 403);
        abort_unless($meeting->status === MeetingStatus::Approved || MeetingAccess::runs($user, $meeting) || MeetingAccess::chairs($user, $meeting), 403);
        activity('meetings')->causedBy($user)->performedOn($meeting)->event('printed')->log('Printed the minutes of '.$meeting->number);

        return $pdf->minutes($meeting);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['nullable', 'string', 'max:255'], 'starts_at' => ['required', 'date'], 'venue' => ['required', 'string', 'max:200'],
        ]);
    }
}
