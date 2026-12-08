<?php

namespace App\Services\Meetings;

use App\Enums\MeetingStatus;
use App\Models\Committee;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Support\MeetingAccess;
use App\Support\WorkingDays;
use Illuminate\Support\Str;

/**
 * Reports for those who run committees (and the EC, for all of them): meetings held and how soon their
 * minutes were approved; action points by owner (given, done, on time, open, overdue); and the action
 * points still open, oldest due first.
 */
class MeetingReportService
{
    public const REPORTS = [
        'committees' => 'Meetings and minutes by committee',
        'owners' => 'Action points by owner',
        'open' => 'Action points still open',
    ];

    public function build(string $report, array $f): array
    {
        $committees = MeetingAccess::scopeRunCommittees(Committee::query(), $f['user'])->orderBy('name')->get();
        $ids = $committees->pluck('id');

        return match ($report) {
            'committees' => $this->committees($committees, $f),
            'owners' => $this->owners($ids->all(), $f),
            'open' => $this->open($ids->all()),
        };
    }

    private function committees($committees, array $f): array
    {
        $rows = [];
        foreach ($committees as $c) {
            $meetings = Meeting::where('committee_id', $c->id)->whereBetween('starts_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
            $held = $meetings->whereNotIn('status', [MeetingStatus::Draft, MeetingStatus::Called, MeetingStatus::Cancelled]);
            $approved = $held->where('status', MeetingStatus::Approved);
            $days = $approved->map(fn ($m) => WorkingDays::between($m->starts_at->copy()->startOfDay(), $m->approved_at->copy()->startOfDay()));
            $actions = MeetingAction::whereIn('meeting_id', $approved->pluck('id'))->get();
            $rows[] = [
                ['text' => $c->name, 'url' => route('meetings.index', ['committee' => $c->id, 'status' => 'all']), 'plain' => true],
                $held->count(), $meetings->where('status', MeetingStatus::Cancelled)->count(), $approved->count(),
                $held->filter(fn ($m) => $m->minutesLate())->count(),
                $days->isEmpty() ? '—' : number_format($days->avg(), 1),
                $actions->count(), $actions->where('status', MeetingAction::DONE)->count(), $actions->filter->isOverdue()->count(),
            ];
        }

        return ['title' => self::REPORTS['committees'], 'intro' => 'Meetings held in the period, how soon their minutes were approved, and their action points.', 'tables' => [[
            'title' => 'By committee',
            'columns' => [['Committee', 'left'], ['Held', 'right'], ['Cancelled', 'right'], ['Minutes approved', 'right'], ['Minutes late', 'right'], ['Average working days to approve', 'right'],
                ['Action points', 'right'], ['Done', 'right'], ['Overdue', 'right']],
            'rows' => $rows, 'foot' => null, 'note' => null,
        ]]];
    }

    private function owners(array $committeeIds, array $f): array
    {
        $actions = MeetingAction::live()->with('owner')->whereHas('meeting', fn ($m) => $m->whereIn('committee_id', $committeeIds)
            ->whereBetween('starts_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59']))->get();
        $rows = $actions->groupBy('owner_id')->map(function ($list) {
            $owner = $list->first()->owner;
            $done = $list->where('status', MeetingAction::DONE);

            return [$owner->name, $owner->designation ?: $owner->rank->label(), $list->count(), $done->count(), $done->filter->doneOnTime()->count(),
                $list->where('status', MeetingAction::OPEN)->count(), $list->filter->isOverdue()->count()];
        })->sortByDesc(fn ($r) => $r[6])->values()->all();

        return ['title' => self::REPORTS['owners'], 'intro' => 'Action points from meetings held in the period, by the person responsible.', 'tables' => [[
            'title' => 'By owner',
            'columns' => [['Owner', 'left'], ['Post', 'left'], ['Given', 'right'], ['Done', 'right'], ['Done on time', 'right'], ['Open', 'right'], ['Overdue', 'right']],
            'rows' => $rows, 'foot' => ['Total', '', $actions->count(), $actions->where('status', MeetingAction::DONE)->count(), $actions->filter->doneOnTime()->count(),
                $actions->where('status', MeetingAction::OPEN)->count(), $actions->filter->isOverdue()->count()],
            'note' => null,
        ]]];
    }

    private function open(array $committeeIds): array
    {
        $actions = MeetingAction::live()->open()->with('owner', 'meeting.committee')
            ->whereHas('meeting', fn ($m) => $m->whereIn('committee_id', $committeeIds))->orderBy('due_on')->get();
        $rows = $actions->map(fn (MeetingAction $a) => [
            ['text' => Str::limit($a->description, 120), 'url' => route('meetings.actions.show', $a), 'plain' => true],
            $a->owner->name, $a->meeting->committee->name.', '.$a->meeting->starts_at->format('j M Y'), $a->due_on->format('j M Y'),
            $a->isOverdue() ? WorkingDays::between($a->due_on, today()).' working days overdue' : 'Not yet due',
        ])->all();

        return ['title' => self::REPORTS['open'], 'intro' => 'Every action point not yet done, oldest due first.', 'tables' => [[
            'title' => 'Open action points', 'columns' => [['Action', 'left'], ['Owner', 'left'], ['Meeting', 'left'], ['Due', 'left'], ['State', 'left']], 'rows' => $rows, 'foot' => null, 'note' => null,
        ]]];
    }
}
