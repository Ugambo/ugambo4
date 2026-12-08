<?php

namespace App\Http\Controllers\Correspondence;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\ReplyTracker;
use App\Models\User;
use App\Services\Correspondence\CorrespondenceService;
use App\Support\CorrespondenceAccess;
use App\Support\Office;
use App\Support\WorkingDays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Replies we owe and replies we await. The lists, and what the office (or the officer) does on a letter's
 * page: start following up, chase, record progress, change the due date, give it to someone else, link
 * the reply, close, reopen.
 */
class ReplyController extends Controller
{
    public const STATUSES = ['open' => 'Open', 'overdue' => 'Overdue', 'week' => 'Due in 5 working days', 'answered' => 'Answered', 'closed' => 'Closed', 'all' => 'All'];

    public function __construct(private CorrespondenceService $replies) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'direction' => ['nullable', Rule::in([ReplyTracker::OWED, ReplyTracker::AWAITED])],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'office' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $direction = $filters['direction'] ?? ReplyTracker::OWED;
        $status = $filters['status'] ?? 'open';
        $runs = CorrespondenceAccess::runsAny($user);
        $mine = ! $runs || $request->boolean('mine');

        $base = CorrespondenceAccess::scope(ReplyTracker::query(), $user)->where('direction', $direction)
            ->when($mine, fn ($q) => $q->where('officer_id', $user->id))
            ->when($filters['office'] ?? null, fn ($q, $o) => $q->where('office_id', $o));
        $counts = [
            'open' => (clone $base)->open()->count(),
            'overdue' => (clone $base)->overdue()->count(),
        ];
        $trackers = (clone $base)
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status === 'week', fn ($q) => $q->dueBy(WorkingDays::add(today(), 5)->toDateString()))
            ->when(in_array($status, ['answered', 'closed'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->whereHas('document', fn ($d) => $d->where(fn ($w) => $w->where('subject', 'like', "%{$t}%")
                ->orWhere('reference', 'like', "%{$t}%")->orWhere('external_party', 'like', "%{$t}%")->orWhere('external_reference', 'like', "%{$t}%"))))
            ->with('document.latestDispatch', 'officer', 'office', 'answer')
            ->orderByRaw("case when status = 'open' then 0 else 1 end")
            ->orderBy($status === 'open' || $status === 'overdue' || $status === 'week' ? 'due_on' : 'updated_at', in_array($status, ['answered', 'closed', 'all'], true) ? 'desc' : 'asc')
            ->paginate(30)->withQueryString();

        $offices = CorrespondenceAccess::seesAll($user)
            ? User::whereIn('id', ReplyTracker::distinct()->pluck('office_id')->filter())->orderBy('id')->get()->mapWithKeys(fn ($u) => [$u->id => Office::label($u)])
            : collect();

        return view('correspondence.index', [
            'trackers' => $trackers, 'direction' => $direction, 'status' => $status, 'mine' => $mine, 'runs' => $runs,
            'filters' => $filters, 'counts' => $counts, 'offices' => $offices, 'statuses' => self::STATUSES,
        ]);
    }

    public function store(Request $request, Document $document): RedirectResponse
    {
        abort_unless(CorrespondenceAccess::canTrack($request->user(), $document), 403);
        $data = $request->validate([
            'due_on' => ['required', 'date', 'after_or_equal:today'],
            'officer_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['due_on.after_or_equal' => 'The due date cannot be in the past.'], ['officer_id' => 'officer']);
        $tracker = $this->replies->track($document, $data, $request->user());

        return back()->with('status', ($tracker->isOwed() ? 'The reply is followed up: due ' : 'Waiting for their reply by ').$tracker->due_on->format('j M Y').', with '.$tracker->officer->name.'.');
    }

    public function chase(Request $request, ReplyTracker $tracker): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']], [], ['note' => $tracker->isOwed() ? 'message' : 'how they were reminded']);
        $this->replies->chase($tracker, $data['note'], $request->user());

        return back()->with('status', $tracker->isOwed() ? 'Chased: '.$tracker->officer?->name.' has been told.' : 'Reminder recorded.');
    }

    public function note(Request $request, ReplyTracker $tracker): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], [], ['body' => 'progress']);
        $this->replies->note($tracker, $data['body'], $request->user());

        return back()->with('status', 'Progress recorded.');
    }

    public function due(Request $request, ReplyTracker $tracker): RedirectResponse
    {
        $data = $request->validate(['due_on' => ['required', 'date', 'after_or_equal:today'], 'reason' => ['required', 'string', 'max:500']],
            ['due_on.after_or_equal' => 'The due date cannot be in the past.']);
        $this->replies->changeDue($tracker, $data['due_on'], $data['reason'], $request->user());

        return back()->with('status', 'Due date changed.');
    }

    public function reassign(Request $request, ReplyTracker $tracker): RedirectResponse
    {
        $data = $request->validate(['officer_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:1000']], [], ['officer_id' => 'officer']);
        $this->replies->reassign($tracker, (int) $data['officer_id'], $data['note'] ?? null, $request->user());

        return back()->with('status', 'Given to '.$tracker->fresh()->officer->name.'.');
    }

    public function attach(Request $request, ReplyTracker $tracker): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:100']]);
        $this->replies->attachReply($tracker, $data['reference'], $request->user());

        return back()->with('status', $tracker->isOwed() ? 'Linked to our reply.' : 'Linked to their reply.');
    }

    public function close(Request $request, ReplyTracker $tracker): RedirectResponse
    {
        $data = $request->validate(['close_reason' => ['required', Rule::in(array_keys(ReplyTracker::CLOSE_REASONS))], 'close_note' => ['required', 'string', 'max:1000']],
            [], ['close_reason' => 'reason', 'close_note' => 'note']);
        $this->replies->close($tracker, $data['close_reason'], $data['close_note'], $request->user());

        return back()->with('status', 'Closed.');
    }

    public function reopen(Request $request, ReplyTracker $tracker): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'due_on' => ['nullable', 'date', 'after_or_equal:today']],
            ['due_on.after_or_equal' => 'The due date cannot be in the past.']);
        $this->replies->reopen($tracker, $data['reason'], $data['due_on'] ?? null, $request->user());

        return back()->with('status', 'Reopened.');
    }
}
