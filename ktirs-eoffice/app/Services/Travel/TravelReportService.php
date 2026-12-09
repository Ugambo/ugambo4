<?php

namespace App\Services\Travel;

use App\Enums\TravelStatus;
use App\Models\Directorate;
use App\Models\TravelRequest;
use App\Models\User;
use App\Support\TravelAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Travel reports for Finance & Accounts, auditors and the EC (Directors and EDs: their directorates):
 * the travel register; advances not yet retired; and spending on travel by directorate.
 */
class TravelReportService
{
    public const REPORTS = [
        'register' => 'Travel register',
        'outstanding' => 'Advances not retired',
        'spending' => 'Travel spending by directorate',
    ];

    public function build(string $report, User $user, string $from, string $to): array
    {
        return match ($report) {
            'register' => $this->register($user, $from, $to),
            'outstanding' => $this->outstanding($user),
            'spending' => $this->spending($user, $from, $to),
        };
    }

    private function base(User $user): Builder
    {
        return TravelAccess::scope(TravelRequest::query(), $user);
    }

    private function approved(User $user, string $from, string $to): Builder
    {
        return $this->base($user)->whereIn('status', [TravelStatus::Approved->value, TravelStatus::Advanced->value, TravelStatus::Retiring->value, TravelStatus::Retired->value])
            ->whereBetween('departs_on', [$from, $to]);
    }

    private function register(User $user, string $from, string $to): array
    {
        $list = $this->approved($user, $from, $to)->with('traveller', 'directorate')->orderBy('departs_on')->get();
        $rows = $list->map(fn (TravelRequest $t) => [$t->number, $t->traveller->name, $t->directorate?->abbreviation ?? '—', $t->destination, $t->period(),
            TravelRequest::naira($t->estimate), $t->advance_paid !== null ? TravelRequest::naira($t->advance_paid) : '—',
            $t->actual_total !== null ? TravelRequest::naira($t->actual_total) : '—', $t->stateLabel()])->all();

        return [
            'title' => 'Travel register',
            'intro' => 'Approved travel leaving in the period, with the advance paid and what was spent.',
            'tables' => [[
                'title' => 'Travel',
                'columns' => [['Reference', 'left'], ['Officer', 'left'], ['Dir.', 'left'], ['Destination', 'left'], ['When', 'left'], ['Estimate', 'right'],
                    ['Advance', 'right'], ['Spent', 'right'], ['Where it stands', 'left']],
                'rows' => $rows,
                'foot' => $rows ? ['Total ('.count($rows).')', '', '', '', '', TravelRequest::naira($list->sum('estimate')), TravelRequest::naira($list->sum('advance_paid')),
                    TravelRequest::naira($list->sum('actual_total')), ''] : null,
                'note' => $rows ? null : 'No approved travel in the period.',
            ]],
        ];
    }

    private function outstanding(User $user): array
    {
        $list = $this->base($user)->whereIn('status', [TravelStatus::Advanced->value, TravelStatus::Retiring->value])
            ->with('traveller', 'directorate')->orderBy('returns_on')->get();
        $rows = $list->map(function (TravelRequest $t) {
            $state = $t->status === TravelStatus::Retiring ? 'With Finance since '.$t->submitted_at->format('j M')
                : ($t->returns_on->isFuture() || $t->returns_on->isToday() ? 'Travelling or not yet back' : ($t->retirementOverdue() ? 'Overdue since '.$t->retireBy()->format('j M') : 'Due by '.$t->retireBy()->format('j M')));

            return [$t->number, $t->traveller->name, $t->directorate?->abbreviation ?? '—', $t->destination, $t->returns_on->format('j M Y'),
                $t->advance_paid_on?->format('j M Y') ?? '—', TravelRequest::naira($t->advance_paid), $state];
        })->all();
        $overdue = $list->filter->retirementOverdue();

        return [
            'title' => 'Advances not retired',
            'intro' => 'Travel advances paid and not yet retired, today. Overdue: not retired within the working days allowed after return.',
            'tables' => [
                ['title' => 'Summary', 'columns' => [['', 'left'], ['Advances', 'right'], ['Amount', 'right']], 'rows' => [
                    ['Travelling or not yet due', $list->count() - $overdue->count() - $list->where('status', TravelStatus::Retiring)->count(),
                        TravelRequest::naira($list->where('status', TravelStatus::Advanced)->reject->retirementOverdue()->sum('advance_paid'))],
                    ['Overdue', $overdue->count(), TravelRequest::naira($overdue->sum('advance_paid'))],
                    ['Retirement with Finance', $list->where('status', TravelStatus::Retiring)->count(), TravelRequest::naira($list->where('status', TravelStatus::Retiring)->sum('advance_paid'))],
                ], 'foot' => ['Total', $list->count(), TravelRequest::naira($list->sum('advance_paid'))]],
                ['title' => 'Advances', 'columns' => [['Reference', 'left'], ['Officer', 'left'], ['Dir.', 'left'], ['Destination', 'left'], ['Back on', 'left'],
                    ['Paid on', 'left'], ['Advance', 'right'], ['Where it stands', 'left']], 'rows' => $rows, 'note' => $rows ? null : 'No advances outstanding.'],
            ],
        ];
    }

    private function spending(User $user, string $from, string $to): array
    {
        $list = $this->approved($user, $from, $to)->get()->groupBy('directorate_id');
        $names = Directorate::whereIn('id', $list->keys()->filter())->pluck('name', 'id');
        $rows = [];
        foreach ($list as $dirId => $trips) {
            $retired = $trips->where('status', TravelStatus::Retired);
            $rows[] = [$names[$dirId] ?? '—', $trips->count(), $trips->sum('nights'), TravelRequest::naira($trips->sum('estimate')),
                TravelRequest::naira($trips->sum('advance_paid')), TravelRequest::naira($retired->sum('actual_total')),
                TravelRequest::naira($retired->where('balance', '>', 0)->sum('balance')), TravelRequest::naira(-$retired->where('balance', '<', 0)->sum('balance'))];
        }
        usort($rows, fn ($a, $b) => strcmp($a[0], $b[0]));
        $all = $list->flatten();
        $retired = $all->where('status', TravelStatus::Retired);

        return [
            'title' => 'Travel spending by directorate',
            'intro' => 'Approved travel leaving in the period. Spent, refunded and reimbursed count retired travel only.',
            'tables' => [[
                'title' => 'Directorates',
                'columns' => [['Directorate', 'left'], ['Trips', 'right'], ['Nights', 'right'], ['Estimates', 'right'], ['Advances paid', 'right'],
                    ['Spent', 'right'], ['Refunded', 'right'], ['Reimbursed', 'right']],
                'rows' => $rows,
                'foot' => $rows ? ['Total', $all->count(), $all->sum('nights'), TravelRequest::naira($all->sum('estimate')), TravelRequest::naira($all->sum('advance_paid')),
                    TravelRequest::naira($retired->sum('actual_total')), TravelRequest::naira($retired->where('balance', '>', 0)->sum('balance')),
                    TravelRequest::naira(-$retired->where('balance', '<', 0)->sum('balance'))] : null,
                'note' => $rows ? null : 'No approved travel in the period.',
            ]],
        ];
    }
}
