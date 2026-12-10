<?php

namespace App\Console\Commands;

use App\Enums\NominationStatus;
use App\Enums\TrainingProgrammeStatus;
use App\Models\TrainingNomination;
use App\Models\TrainingProgramme;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\TrainingAccess;
use App\Support\WorkingDays;
use Illuminate\Console\Command;

/**
 * Working days: chases heads for training requests to recommend and HR for nominations to approve and
 * reports back to review once they have waited three working days; reminds officers of training starting on
 * the next working day and of reports back due (or overdue); and tells HR of programmes past their start
 * with attendance not yet recorded. One notice per person.
 */
class TrainingReminders extends Command
{
    protected $signature = 'training:reminders';

    protected $description = 'Remind heads, HR and officers of training nominations, start dates and reports back';

    public const WAIT_DAYS = 3;

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $lines = [];
        $managers = TrainingAccess::managers()->pluck('id')->all();
        $cutoff = WorkingDays::overdueCutoff(self::WAIT_DAYS);
        $nextDay = WorkingDays::add(today(), 1)->toDateString();

        foreach (TrainingNomination::where('status', NominationStatus::Requested->value)->where('updated_at', '<', $cutoff)->get() as $n) {
            if ($n->recommender_id) {
                $lines[$n->recommender_id]['recommend'] = ($lines[$n->recommender_id]['recommend'] ?? 0) + 1;
            }
        }
        $approve = TrainingNomination::where('status', NominationStatus::Nominated->value)->where('updated_at', '<', $cutoff)->count();
        $review = TrainingNomination::where('status', NominationStatus::Reported->value)->where('updated_at', '<', $cutoff)->count();
        $attendance = TrainingProgramme::where('status', TrainingProgrammeStatus::Open->value)->where('starts_on', '<', today()->toDateString())
            ->whereHas('nominations', fn ($q) => $q->where('status', NominationStatus::Approved->value))->pluck('title')->all();
        foreach ($managers as $id) {
            foreach (array_filter(['approve' => $approve, 'review' => $review]) as $k => $v) {
                $lines[$id][$k] = $v;
            }
            if ($attendance) {
                $lines[$id]['attendance'] = $attendance;
            }
        }
        foreach (TrainingNomination::where('status', NominationStatus::Approved->value)
            ->whereHas('programme', fn ($q) => $q->where('status', TrainingProgrammeStatus::Open->value)->whereBetween('starts_on', [today()->addDay()->toDateString(), $nextDay]))
            ->with('programme')->get() as $n) {
            $lines[$n->user_id]['starts'][$n->id] = $n->programme->title.' ('.$n->programme->starts_on->format('j M').($n->programme->venue ? ', '.$n->programme->venue : '').')';
        }
        foreach (TrainingNomination::where('status', NominationStatus::Attended->value)->where('report_due_on', '<=', $nextDay)->with('programme')->get() as $n) {
            $lines[$n->user_id][$n->report_due_on->lt(today()) ? 'reportLate' : 'reportDue'][$n->id] = $n->programme->title;
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['starts']) ? 'Your training starts on the next working day: '.implode('; ', $l['starts']) : null,
                isset($l['reportLate']) ? 'Your report back is overdue: '.implode('; ', $l['reportLate']) : null,
                isset($l['reportDue']) ? 'Your report back is due: '.implode('; ', $l['reportDue']) : null,
                isset($l['recommend']) ? $l['recommend'].' training request(s) waiting for your recommendation' : null,
                isset($l['approve']) ? $l['approve'].' training nomination(s) waiting for HR approval' : null,
                isset($l['review']) ? $l['review'].' report(s) back waiting for HR' : null,
                isset($l['attendance']) ? 'Attendance to record: '.implode('; ', $l['attendance']) : null,
            ]);
            $mine = isset($l['starts']) || isset($l['reportLate']) || isset($l['reportDue']);
            [$route, $params] = array_keys($l) === ['attendance'] ? ['hr.training.index', []] : ['hr.training.nominations.index', ['status' => $mine ? 'mine' : 'to_me']];
            $user->notify(new OfficeNotice('Training: action due', implode('. ', $parts).'.', $route, $params, 'Training'));
            $sent++;
        }
        $this->info("Sent {$sent} training reminder(s).");

        return self::SUCCESS;
    }
}
