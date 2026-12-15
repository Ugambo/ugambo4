<?php

namespace App\Console\Commands;

use App\Models\DirectiveAssignment;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\WorkingDays;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Working days: one note to each officer with directive parts and tasks overdue or due by the next working day,
 * and one to each issuer with work reported done and waiting for them longer than the review period.
 */
class DirectiveReminders extends Command
{
    protected $signature = 'directives:reminders';

    protected $description = 'Remind officers of directives and tasks due or overdue, and issuers of work to accept';

    public function handle(): int
    {
        if (! WorkingDays::isWorkingDay(today())) {
            return self::SUCCESS;
        }
        $by = WorkingDays::add(today(), 1)->toDateString();
        $sent = 0;

        $parts = DirectiveAssignment::whereIn('status', ['assigned', 'acknowledged', 'in_progress'])
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhereDate('reminded_at', '<', today()->toDateString()))
            ->whereHas('directive', fn ($d) => $d->where('status', 'open')->whereDate('due_on', '<=', $by))->with('directive')->get()->groupBy('user_id');
        $tasks = Task::whereIn('status', ['todo', 'in_progress'])->whereNotNull('due_on')->whereDate('due_on', '<=', $by)
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhereDate('reminded_at', '<', today()->toDateString()))->get()->groupBy('assigned_to');

        foreach (User::active()->whereIn('id', $parts->keys()->merge($tasks->keys())->unique())->get() as $user) {
            $p = $parts->get($user->id, collect());
            $t = $tasks->get($user->id, collect());
            $late = $p->filter(fn ($a) => $a->directive->due_on->lt(today()))->count() + $t->filter(fn ($x) => $x->due_on->lt(today()))->count();
            $lines = $p->map(fn ($a) => 'Directive '.$a->directive->number.' ('.$a->directive->subject.'), due '.$a->directive->due_on->format('j M'))
                ->merge($t->map(fn ($x) => 'Task '.$x->title.', due '.$x->due_on->format('j M')))->take(6);
            $more = $p->count() + $t->count() - $lines->count();
            Notification::send($user, new OfficeNotice(
                $late ? $late.' overdue: directives and tasks' : 'Directives and tasks due soon',
                $lines->join('; ').($more > 0 ? '; and '.$more.' more' : '').'.',
                $p->count() === 1 && $t->isEmpty() ? 'directives.show' : ($p->isEmpty() ? 'tasks.index' : 'directives.index'),
                $p->count() === 1 && $t->isEmpty() ? ['directive' => $p->first()->directive_id] : [],
                'Directives and tasks'));
            $sent++;
        }
        DirectiveAssignment::whereKey($parts->flatten()->pluck('id')->all())->update(['reminded_at' => now()]);
        Task::whereKey($tasks->flatten()->pluck('id')->all())->update(['reminded_at' => now()]);

        // Issuers and whoever gave a task: work reported done and not yet accepted or returned
        $cutoff = WorkingDays::overdueCutoff((int) Setting::get('directive_review_days'));
        $waitingParts = DirectiveAssignment::where('status', 'submitted')->where('submitted_at', '<', $cutoff)
            ->whereHas('directive', fn ($d) => $d->where('status', 'open'))->with('directive')->get()->groupBy(fn ($a) => $a->directive->issued_by);
        $waitingTasks = Task::where('status', 'review')->whereColumn('assigned_to', '!=', 'assigned_by')->where('submitted_at', '<', $cutoff)
            ->selectRaw('assigned_by, count(*) as n')->groupBy('assigned_by')->pluck('n', 'assigned_by');
        foreach (User::active()->whereIn('id', $waitingParts->keys()->merge($waitingTasks->keys())->unique())->get() as $issuer) {
            $np = $waitingParts->get($issuer->id, collect())->count();
            $nt = (int) ($waitingTasks[$issuer->id] ?? 0);
            Notification::send($issuer, new OfficeNotice('Work reported done, waiting for you',
                collect([$np ? $np.' directive '.str('part')->plural($np) : null, $nt ? $nt.' '.str('task')->plural($nt) : null])->filter()->join(' and ').' to accept or return.',
                $np ? 'directives.index' : 'tasks.index', $np ? ['view' => 'given', 'status' => 'review'] : ['view' => 'given'], 'Directives and tasks'));
            $sent++;
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
