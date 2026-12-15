<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\DirectiveAssignment;
use App\Models\Task;
use App\Models\User;
use App\Support\CsvReader;
use App\Support\DirectiveAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** How the people under me are doing with directives and tasks over a period: given, done, on time, overdue now. */
class WorkReportController extends Controller
{
    public function __invoke(Request $request): View|Response
    {
        $user = $request->user();
        abort_unless(DirectiveAccess::issues($user), 403);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'sort' => ['nullable', 'in:name,overdue,late']]);
        $from = isset($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : today()->startOfMonth()->subMonths(2);
        $to = isset($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : today()->endOfDay();
        $people = DirectiveAccess::recipients($user)->with('directorate')->get();
        $ids = $people->modelKeys();

        $parts = DirectiveAssignment::whereIn('user_id', $ids)->whereHas('directive', fn ($d) => $d->whereBetween('created_at', [$from, $to]))->with('directive')->get()->groupBy('user_id');
        $tasks = Task::whereIn('assigned_to', $ids)->whereColumn('assigned_to', '!=', 'assigned_by')->whereBetween('created_at', [$from, $to])->get()->groupBy('assigned_to');
        $overdueParts = DirectiveAssignment::whereIn('user_id', $ids)->whereIn('status', ['assigned', 'acknowledged', 'in_progress'])
            ->whereHas('directive', fn ($d) => $d->where('status', 'open')->whereDate('due_on', '<', today()))->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');
        $overdueTasks = Task::whereIn('assigned_to', $ids)->whereIn('status', ['todo', 'in_progress'])->whereDate('due_on', '<', today())
            ->selectRaw('assigned_to, count(*) as n')->groupBy('assigned_to')->pluck('n', 'assigned_to');

        $rows = $people->map(function (User $u) use ($parts, $tasks, $overdueParts, $overdueTasks) {
            $p = $parts->get($u->id, collect());
            $t = $tasks->get($u->id, collect());
            $pDone = $p->filter(fn ($a) => $a->status->value === 'completed');
            $tDone = $t->filter(fn ($x) => $x->status->value === 'done');
            $late = $pDone->filter(fn ($a) => $a->submitted_at && $a->submitted_at->toDateString() > $a->directive->due_on->toDateString())->count()
                + $tDone->filter(fn ($x) => $x->doneOnTime() === false)->count();

            return [
                'user' => $u, 'directives' => $p->count(), 'directives_done' => $pDone->count(), 'tasks' => $t->count(), 'tasks_done' => $tDone->count(),
                'late' => $late, 'overdue' => (int) ($overdueParts[$u->id] ?? 0) + (int) ($overdueTasks[$u->id] ?? 0),
                'on_time' => ($n = $pDone->count() + $tDone->count()) ? (int) round(100 * ($n - $late) / $n) : null,
            ];
        })->filter(fn ($r) => $r['directives'] || $r['tasks'] || $r['overdue']);
        $rows = (match ($filters['sort'] ?? 'name') {
            'overdue' => $rows->sortByDesc('overdue'),
            'late' => $rows->sortByDesc('late'),
            default => $rows->sortBy(fn ($r) => $r['user']->name),
        })->values();

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Officer', 'Department', 'Directives received', 'Directives completed', 'Tasks given', 'Tasks done', 'Finished late', 'Overdue now', 'On time %']);
                foreach ($rows as $r) {
                    fputcsv($out, array_map([CsvReader::class, 'safe'], [$r['user']->name, $r['user']->directorate?->abbreviation, $r['directives'], $r['directives_done'],
                        $r['tasks'], $r['tasks_done'], $r['late'], $r['overdue'], $r['on_time']]));
                }
                fclose($out);
            }, 'directives-and-tasks-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('directives.report', ['rows' => $rows, 'from' => $from, 'to' => $to, 'filters' => $filters]);
    }
}
