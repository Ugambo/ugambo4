<?php

namespace App\Services\Correspondence;

use App\Models\ReplyTracker;
use App\Models\User;
use App\Support\CorrespondenceAccess;
use App\Support\Office;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Reports for the offices (and the EC, for all of them): replies owed and awaited by office (on time,
 * late, still open, overdue, working days to reply); replies owed by officer; and everything still open,
 * oldest due first.
 */
class ReplyReportService
{
    public const REPORTS = [
        'offices' => 'Replies by office',
        'officers' => 'Replies owed by officer',
        'open' => 'Replies still open',
    ];

    public function build(string $report, array $f): array
    {
        $user = $f['user'];
        $officeIds = CorrespondenceAccess::seesAll($user)
            ? ReplyTracker::distinct()->pluck('office_id')->filter()->map(fn ($id) => (int) $id)->all()
            : CorrespondenceAccess::offices($user);
        $offices = User::whereIn('id', $officeIds ?: [0])->orderBy('id')->get();

        return match ($report) {
            'offices' => $this->offices($offices, $f),
            'officers' => $this->officers($offices->pluck('id')->all(), $f),
            'open' => $this->open($offices->pluck('id')->all()),
        };
    }

    private function inPeriod(array $officeIds, string $direction, array $f): Collection
    {
        return ReplyTracker::whereIn('office_id', $officeIds ?: [0])->where('direction', $direction)
            ->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->with('document.latestDispatch')->get();
    }

    private function offices(Collection $offices, array $f): array
    {
        $owed = [];
        $awaited = [];
        foreach ($offices as $office) {
            $list = $this->inPeriod([$office->id], ReplyTracker::OWED, $f);
            $answered = $list->where('status', ReplyTracker::ANSWERED);
            $days = $answered->map->workingDaysToAnswer()->filter(fn ($d) => $d !== null);
            $owed[] = [Office::label($office), $list->count(), $answered->count(), $answered->filter->answeredOnTime()->count(),
                $list->where('status', ReplyTracker::CLOSED)->count(), $list->where('status', ReplyTracker::OPEN)->count(), $list->filter->isOverdue()->count(),
                $days->isEmpty() ? '—' : number_format($days->avg(), 1)];

            $list = $this->inPeriod([$office->id], ReplyTracker::AWAITED, $f);
            $answered = $list->where('status', ReplyTracker::ANSWERED);
            $awaited[] = [Office::label($office), $list->count(), $answered->count(), $answered->filter->answeredOnTime()->count(),
                $list->where('status', ReplyTracker::CLOSED)->count(), $list->where('status', ReplyTracker::OPEN)->count(), $list->filter->isOverdue()->count(),
                (string) $list->sum('chases')];
        }

        return ['title' => self::REPORTS['offices'], 'intro' => 'Letters whose reply was followed up from the period, by the office that followed it up.', 'tables' => [
            ['title' => 'Replies we owe', 'columns' => [['Office', 'left'], ['Followed up', 'right'], ['Replied', 'right'], ['On time', 'right'], ['Closed without a reply', 'right'],
                ['Still open', 'right'], ['Overdue', 'right'], ['Average working days to reply', 'right']], 'rows' => $owed, 'foot' => null,
                'note' => 'Working days to reply count from the day the letter was received to the day our reply was dispatched.'],
            ['title' => 'Replies we await', 'columns' => [['Office', 'left'], ['Followed up', 'right'], ['Received', 'right'], ['By the date', 'right'], ['Closed', 'right'],
                ['Still open', 'right'], ['Overdue', 'right'], ['Reminders sent', 'right']], 'rows' => $awaited, 'foot' => null, 'note' => null],
        ]];
    }

    private function officers(array $officeIds, array $f): array
    {
        $rows = [];
        foreach ($this->inPeriod($officeIds, ReplyTracker::OWED, $f)->load('officer')->groupBy('officer_id') as $list) {
            $officer = $list->first()->officer;
            $answered = $list->where('status', ReplyTracker::ANSWERED);
            $rows[] = [$officer?->name ?? '—', $officer?->designation ?? '', $list->count(), $answered->count(), $answered->filter->answeredOnTime()->count(),
                $list->where('status', ReplyTracker::OPEN)->count(), $list->filter->isOverdue()->count(), (string) $list->sum('chases')];
        }
        usort($rows, fn ($a, $b) => [$b[6], $a[0]] <=> [$a[6], $b[0]]);

        return ['title' => self::REPORTS['officers'], 'intro' => 'Replies owed from the period, by the officer who has them now.', 'tables' => [[
            'title' => 'By officer', 'columns' => [['Officer', 'left'], ['Post', 'left'], ['Given', 'right'], ['Replied', 'right'], ['On time', 'right'],
                ['Still open', 'right'], ['Overdue', 'right'], ['Times chased', 'right']], 'rows' => $rows, 'foot' => null, 'note' => null,
        ]]];
    }

    private function open(array $officeIds): array
    {
        $rows = ReplyTracker::open()->whereIn('office_id', $officeIds ?: [0])->with('document', 'officer', 'office')->orderBy('due_on')->get()
            ->map(fn (ReplyTracker $t) => [
                $t->isOwed() ? 'We owe' : 'We await',
                ['text' => Str::limit($t->document->subject, 90), 'url' => route('documents.show', $t->document), 'plain' => true],
                $t->party(), Office::label($t->office), $t->officer?->name ?? '—', $t->due_on->format('j M Y'), $t->stateLabel(), (string) $t->chases,
            ])->all();

        return ['title' => self::REPORTS['open'], 'intro' => 'Every reply still open, oldest due first.', 'tables' => [[
            'title' => 'Still open', 'columns' => [['', 'left'], ['Letter', 'left'], ['From or to', 'left'], ['Office', 'left'], ['Officer', 'left'], ['Due', 'left'], ['State', 'left'], ['Chased', 'right']],
            'rows' => $rows, 'foot' => null, 'note' => null,
        ]]];
    }
}
