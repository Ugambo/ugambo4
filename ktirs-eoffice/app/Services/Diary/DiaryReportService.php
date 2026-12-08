<?php

namespace App\Services\Diary;

use App\Models\AppointmentRequest;
use App\Models\DiaryEntry;
use App\Models\User;
use App\Models\Visitor;
use App\Support\Office;
use App\Support\WorkingDays;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Diary reports for the offices (the EC: every office): the visitors register; engagements by office
 * and kind; appointment requests answered and how quickly.
 */
class DiaryReportService
{
    public const REPORTS = [
        'visitors' => 'Visitors register',
        'engagements' => 'Engagements by office',
        'requests' => 'Appointment requests',
    ];

    /** @param  Collection<int, User>  $offices */
    public function build(string $report, Collection $offices, string $from, string $to): array
    {
        $period = [$from.' 00:00:00', $to.' 23:59:59'];

        return match ($report) {
            'visitors' => $this->visitors($offices, $period),
            'engagements' => $this->engagements($offices, $period),
            'requests' => $this->requests($offices, $period),
        };
    }

    private function visitors(Collection $offices, array $period): array
    {
        $list = Visitor::whereIn('office_id', $offices->pluck('id'))->whereBetween('arrived_at', $period)
            ->with('office', 'referredTo')->orderBy('arrived_at')->get();
        $rows = $list->map(fn (Visitor $v) => [$v->arrived_at->format('j M Y, H:i'), $v->name, $v->organisation ?? '—', $v->purpose,
            Office::label($v->office), $v->outcomeLabel(), $v->left_at?->format('H:i') ?? '—'])->all();
        $byOutcome = collect(Visitor::OUTCOMES)->map(fn ($label, $k) => [$label, $list->where('outcome', $k)->count()])->values()->all();

        return [
            'title' => 'Visitors register',
            'intro' => 'Everyone signed in at the office, with what happened.',
            'tables' => [
                ['title' => 'Summary', 'columns' => [['What happened', 'left'], ['Visitors', 'right']], 'rows' => $byOutcome, 'foot' => ['Total', $list->count()]],
                ['title' => 'Visitors', 'columns' => [['Arrived', 'left'], ['Name', 'left'], ['Organisation', 'left'], ['Purpose', 'left'], ['Office', 'left'], ['What happened', 'left'], ['Left', 'right']],
                    'rows' => $rows, 'note' => $rows ? null : 'No visitors in the period.'],
            ],
        ];
    }

    private function engagements(Collection $offices, array $period): array
    {
        $rows = [];
        $totals = array_fill(0, 7, 0);
        foreach ($offices as $office) {
            $list = DiaryEntry::where('office_id', $office->id)->whereBetween('starts_at', $period)->get();
            $active = $list->where('status', '!=', DiaryEntry::CANCELLED);
            $awayDays = $active->where('kind', 'away')->sum(fn ($e) => WorkingDays::between($e->starts_at->copy()->subDay(), $e->ends_at->copy()->subSecond()));
            $meetings = DiaryService::committeeMeetings($office->id, Carbon::parse($period[0]), Carbon::parse($period[1])->addSecond())->count();
            $line = [$active->where('kind', 'appointment')->count(), $active->where('kind', 'meeting')->count() + $meetings, $active->where('kind', 'event')->count(),
                $awayDays, $list->where('status', DiaryEntry::HELD)->count(), $list->where('status', DiaryEntry::CANCELLED)->count(),
                Visitor::where('office_id', $office->id)->whereBetween('arrived_at', $period)->count()];
            foreach ($line as $i => $n) {
                $totals[$i] += $n;
            }
            $rows[] = array_merge([Office::label($office)], $line);
        }

        return [
            'title' => 'Engagements by office',
            'intro' => 'Engagements in the diaries (meetings include committee meetings the principal was called to), working days away, and visitors.',
            'tables' => [[
                'title' => 'Offices',
                'columns' => [['Office', 'left'], ['Appointments', 'right'], ['Meetings', 'right'], ['Events', 'right'], ['Working days away', 'right'], ['Marked held', 'right'], ['Cancelled', 'right'], ['Visitors', 'right']],
                'rows' => $rows, 'foot' => count($rows) > 1 ? array_merge(['Total'], $totals) : null,
            ]],
        ];
    }

    private function requests(Collection $offices, array $period): array
    {
        $rows = [];
        foreach ($offices as $office) {
            $list = AppointmentRequest::where('office_id', $office->id)->whereBetween('created_at', $period)->get();
            $answered = $list->whereIn('status', [AppointmentRequest::BOOKED, AppointmentRequest::DECLINED])->filter(fn ($r) => $r->responded_at);
            $days = $answered->map(fn ($r) => WorkingDays::between($r->created_at->copy()->startOfDay(), $r->responded_at->copy()->startOfDay()));
            $rows[] = [Office::label($office), $list->count(), $list->where('status', AppointmentRequest::BOOKED)->count(), $list->where('status', AppointmentRequest::DECLINED)->count(),
                $list->where('status', AppointmentRequest::WITHDRAWN)->count(), $list->where('status', AppointmentRequest::PENDING)->count(),
                $days->isEmpty() ? '—' : number_format($days->avg(), 1)];
        }

        return [
            'title' => 'Appointment requests',
            'intro' => 'Requests from staff to see the principal, and how quickly the office answered them (working days).',
            'tables' => [[
                'title' => 'Offices',
                'columns' => [['Office', 'left'], ['Received', 'right'], ['Booked', 'right'], ['Declined', 'right'], ['Withdrawn', 'right'], ['Waiting', 'right'], ['Days to answer', 'right']],
                'rows' => $rows,
            ]],
        ];
    }
}
