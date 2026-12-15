<?php

namespace App\Console\Commands;

use App\Enums\NtrReturnStatus;
use App\Models\NtrFollowUp;
use App\Models\NtrMda;
use App\Models\NtrReturn;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\NtrAccess;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Weekday mornings, for Non-Tax Revenue: follow-ups whose date has come (to the MDA's desk officer, or to all the
 * officers when it has none); returns recorded but not checked in time (to the officers); and, on Mondays and on
 * the day after returns fall due, the MDAs behind with their returns (to each desk officer, and the total to the
 * Director).
 */
class NtrReminders extends Command
{
    protected $signature = 'ntr:reminders';

    protected $description = 'Reminders for Non-Tax Revenue: follow-ups due, returns to check, MDAs behind with returns';

    public function handle(): int
    {
        $sent = 0;
        $officers = NtrAccess::officers();
        $ownerOf = fn (NtrMda $m): Collection => $m->deskOfficer?->is_active ? collect([$m->deskOfficer]) : $officers;

        // Follow-ups due
        $due = NtrFollowUp::pending()->where('follow_up_on', '<', today()->addDay()->toDateString())->with('mda.deskOfficer')->get();
        $byPerson = [];
        foreach ($due as $f) {
            foreach ($ownerOf($f->mda) as $u) {
                $byPerson[$u->id][] = $f;
            }
        }
        foreach ($byPerson as $id => $list) {
            $names = collect($list)->map(fn ($f) => $f->mda->name)->unique()->take(3)->join(', ');
            User::find($id)?->notify(new OfficeNotice('MDAs to follow up', count($list).' follow-up(s) due: '.$names.(count($list) > 3 ? ' and others' : '').'.',
                'ntr.follow-ups.index', ['show' => 'due']));
            $sent++;
        }

        // Returns waiting too long to be checked
        $cutoff = WorkingDays::overdueCutoff((int) Setting::get('ntr_check_days', 5));
        $waiting = NtrReturn::where('status', NtrReturnStatus::Received->value)->where('updated_at', '<', $cutoff)->count();
        if ($waiting) {
            foreach ($officers as $u) {
                $u->notify(new OfficeNotice('Returns to check', "{$waiting} return(s) from MDAs have waited more than ".Setting::get('ntr_check_days', 5).' working days to be checked.', 'ntr.returns.index', []));
                $sent++;
            }
        }

        // MDAs behind: on Mondays, and on the first weekday after the due day
        $dueDay = NtrAccess::returnDueDay();
        $afterDue = CarbonImmutable::today()->day($dueDay)->addDay();
        while ($afterDue->isWeekend()) {
            $afterDue = $afterDue->addDay();
        }
        if (today()->isMonday() || today()->isSameDay($afterDue)) {
            $behind = NtrMda::active()->with('returns', 'deskOfficer')->get()->map(fn ($m) => [$m, count($m->outstandingPeriods())])->filter(fn ($x) => $x[1] > 0);
            $perOfficer = [];
            foreach ($behind as [$m, $n]) {
                foreach ($ownerOf($m) as $u) {
                    $perOfficer[$u->id][] = $m->name.' ('.$n.')';
                }
            }
            $head = NtrAccess::head();
            foreach ($perOfficer as $id => $names) {
                if ($head && $id === $head->id) {
                    continue;
                }
                User::find($id)?->notify(new OfficeNotice('MDAs behind with returns', count($names).' of your MDAs: '.implode(', ', array_slice($names, 0, 5)).(count($names) > 5 ? ' …' : '').'. Send a reminder letter from the MDA\'s page.',
                    'ntr.mdas.index', ['show' => 'behind']));
                $sent++;
            }
            if ($head && $behind->isNotEmpty()) {
                $head->notify(new OfficeNotice('MDAs behind with returns', $behind->count().' MDA(s) have '.$behind->sum(fn ($x) => $x[1]).' return(s) outstanding.', 'ntr.reports', ['report' => 'outstanding']));
                $sent++;
            }
        }

        $this->info("Sent {$sent} notice(s).");

        return self::SUCCESS;
    }
}
