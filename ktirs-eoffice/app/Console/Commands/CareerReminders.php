<?php

namespace App\Console\Commands;

use App\Enums\AppraisalStatus;
use App\Enums\ConfirmationStatus;
use App\Enums\IdCardStatus;
use App\Enums\PromotionExerciseStatus;
use App\Enums\StaffStatus;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Confirmation;
use App\Models\IdCard;
use App\Models\PromotionExercise;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Hr\AppraisalService;
use App\Services\Hr\ConfirmationService;
use App\Support\AppraisalAccess;
use App\Support\ConfirmationAccess;
use App\Support\HrAccess;
use App\Support\IdCardAccess;
use App\Support\WorkingDays;
use Illuminate\Console\Command;

/**
 * Working days. Appraisal: completes forms not signed as seen by their date; reminds officers of a self-assessment
 * due on the next working day (and, on Mondays, of one overdue) and of a form to sign by the next working day; chases
 * reporting and countersigning officers once a form has waited the chase days; tells HR of disagreements to settle
 * and forms with no reporting officer. Promotion: chases the EC for a list waiting three working days. ID cards:
 * tells HR of cards approved but not printed, and printed but not collected, and on Mondays of leavers still holding
 * one; on Mondays tells officers whose card expires within the notice days. Confirmation of appointment: see
 * confirmationReminders(). One notice per person and subject.
 */
class CareerReminders extends Command
{
    protected $signature = 'hr:career-reminders';

    protected $description = 'Appraisal, promotion and ID card reminders; completes appraisals not signed as seen in time';

    public const EC_WAIT_DAYS = 3;

    public const PRINT_WAIT_DAYS = 3;

    public const COLLECT_WAIT_DAYS = 10;

    public function handle(AppraisalService $appraisals): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $monday = today()->isMonday();
        $nextDay = WorkingDays::add(today(), 1)->toDateString();
        $taken = 0;
        foreach (Appraisal::where('status', AppraisalStatus::Acknowledging->value)->whereDate('acknowledge_due_on', '<', today())->get() as $a) {
            $appraisals->takeAsSeen($a);
            $taken++;
        }

        /** @var array<int, array<string, array<int, string>>> $appraisal user id => kind => lines */
        $appraisal = [];
        $hr = AppraisalAccess::managers()->pluck('id')->all();
        foreach (AppraisalCycle::where('status', 'open')->get() as $cycle) {
            $selfDue = $cycle->self_due_on->toDateString() === $nextDay;
            $selfLate = $cycle->self_due_on->lt(today()) && $monday;
            if ($selfDue || $selfLate) {
                foreach ($cycle->appraisals()->where('status', AppraisalStatus::SelfAssessment->value)->whereNotNull('user_id')->get() as $a) {
                    $appraisal[$a->user_id]['self'][$a->id] = $cycle->year.($selfDue ? ': due '.$cycle->self_due_on->format('j M') : ': overdue since '.$cycle->self_due_on->format('j M'));
                }
            }
            $cutoff = WorkingDays::overdueCutoff((int) Setting::get('appraisal_chase_days', 5));
            foreach ($cycle->appraisals()->whereIn('status', [AppraisalStatus::Reporting->value, AppraisalStatus::Countersigning->value])->where('updated_at', '<', $cutoff)->get() as $a) {
                $who = $a->status === AppraisalStatus::Reporting ? $a->reporting_officer_id : $a->countersigning_officer_id;
                if ($who) {
                    $appraisal[$who]['review'][$a->id] = $a->id;
                }
            }
            $noOfficer = $cycle->appraisals()->whereIn('status', AppraisalStatus::openValues())->whereNull('reporting_officer_id')->count();
            foreach ($noOfficer ? $hr : [] as $id) {
                $appraisal[$id]['noOfficer'][$cycle->id] = $noOfficer.' '.$cycle->year.' form(s) with no reporting officer';
            }
        }
        foreach (Appraisal::where('status', AppraisalStatus::Acknowledging->value)->whereDate('acknowledge_due_on', $nextDay)->whereNotNull('user_id')->get() as $a) {
            $appraisal[$a->user_id]['sign'][$a->id] = $a->acknowledge_due_on->format('j M');
        }
        $disputed = Appraisal::where('status', AppraisalStatus::Disputed->value)->count();
        foreach ($disputed ? $hr : [] as $id) {
            $appraisal[$id]['disputed'][0] = (string) $disputed;
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($appraisal))->get() as $user) {
            $l = $appraisal[$user->id];
            $parts = array_filter([
                isset($l['self']) ? 'Your self-assessment for '.implode('; ', $l['self']) : null,
                isset($l['sign']) ? 'Read your appraisal and sign it as seen by '.reset($l['sign']).', or it is taken as seen' : null,
                isset($l['review']) ? count($l['review']).' appraisal form(s) waiting for you to report or countersign' : null,
                isset($l['disputed']) ? reset($l['disputed']).' disagreement(s) about an appraisal for HR to settle' : null,
                isset($l['noOfficer']) ? implode('; ', $l['noOfficer']) : null,
            ]);
            $own = isset($l['self']) || isset($l['sign']);
            $target = $own && count($l['self'] ?? []) + count($l['sign'] ?? []) === 1 && count($l) === 1 ? [(int) array_key_first($l['self'] ?? $l['sign'])] : null;
            $user->notify(new OfficeNotice('Appraisal: action due', implode('. ', $parts).'.', $target ? 'hr.appraisals.show' : 'hr.appraisals.index', $target ?? [], 'Appraisal'));
            $sent++;
        }

        $waiting = PromotionExercise::where('status', PromotionExerciseStatus::Submitted->value)->where('submitted_at', '<', WorkingDays::overdueCutoff(self::EC_WAIT_DAYS))->get();
        if ($waiting->isNotEmpty() && ($ec = HrAccess::chairman())) {
            $ec->notify(new OfficeNotice('Promotion list waiting for your approval', 'The '.$waiting->pluck('year')->implode(', ').' promotion list is waiting for your decision.',
                'hr.promotions.show', [$waiting->first()->id], 'Promotion'));
            $sent++;
        }

        $toPrint = IdCard::where('status', IdCardStatus::Approved->value)->where('decided_at', '<', WorkingDays::overdueCutoff(self::PRINT_WAIT_DAYS))->count();
        $toCollect = IdCard::where('status', IdCardStatus::Printed->value)->where('printed_at', '<', WorkingDays::overdueCutoff(self::COLLECT_WAIT_DAYS))->count();
        $leavers = $monday ? IdCard::where('status', IdCardStatus::Issued->value)
            ->whereHas('staff', fn ($s) => $s->withTrashed()->whereNotIn('status', [StaffStatus::Active->value, StaffStatus::Suspended->value]))->count() : 0;
        $parts = array_filter([
            $toPrint ? $toPrint.' approved ID card(s) not yet printed' : null,
            $toCollect ? $toCollect.' printed ID card(s) not collected' : null,
            $leavers ? $leavers.' ID card(s) still held by officers who have left: recover or withdraw them' : null,
        ]);
        if ($parts) {
            foreach (IdCardAccess::managers() as $user) {
                $user->notify(new OfficeNotice('ID cards: action due', implode('. ', $parts).'.', 'hr.id-cards.index', ['view' => $toPrint ? 'approved' : ($toCollect ? 'printed' : 'leavers')], 'ID cards'));
                $sent++;
            }
        }
        if ($monday) {
            $days = (int) Setting::get('id_card_notice_days', 30);
            foreach (IdCard::where('status', IdCardStatus::Issued->value)->whereDate('expires_on', '<=', today()->addDays($days))->whereNotNull('user_id')
                ->whereDoesntHave('staff.idCards', fn ($q) => $q->whereIn('status', [IdCardStatus::Requested->value, IdCardStatus::Approved->value, IdCardStatus::Printed->value]))
                ->with('user')->get() as $card) {
                if ($card->user?->is_active) {
                    $card->user->notify(new OfficeNotice('Your ID card '.($card->isExpired() ? 'has expired' : 'expires soon'), 'Card '.$card->number.' '.($card->isExpired() ? 'expired' : 'expires').' on '.$card->expires_on->format('j M Y').'. Ask HR for a renewal.',
                        'hr.id-cards.index', [], $card->number));
                    $sent++;
                }
            }
        }
        $sent += $this->confirmationReminders($monday, $nextDay);
        $this->info("Completed {$taken} appraisal(s) as seen; sent {$sent} reminder(s).");

        return self::SUCCESS;
    }

    /**
     * Confirmation of appointment: heads with a report due by the next working day or overdue; HR, on Mondays, of
     * officers due for confirmation and not yet started, reports in waiting for HR, and confirmations now due again
     * after an extension; the approver of recommendations waiting three working days.
     */
    private function confirmationReminders(bool $monday, string $nextDay): int
    {
        $sent = 0;
        $reports = Confirmation::where('status', ConfirmationStatus::ReportRequested->value)->where('report_due_on', '<=', $nextDay)->with('staff')->get()->groupBy('reporter_id');
        foreach (User::active()->whereIn('id', $reports->keys()->filter()->all())->get() as $user) {
            $list = $reports[$user->id];
            $late = $list->filter->isReportOverdue();
            $user->notify(new OfficeNotice('Confirmation report '.($late->isNotEmpty() ? 'overdue' : 'due'), 'Your report on '.$list->map(fn ($c) => $c->staff?->displayName())->filter()->join(', ')
                .($late->isNotEmpty() ? ' is overdue.' : ' is due by tomorrow.'), $list->count() === 1 ? 'hr.confirmations.show' : 'hr.confirmations.index', $list->count() === 1 ? [$list->first()->id] : ['status' => 'mine'], 'Confirmation'));
            $sent++;
        }
        if ($monday) {
            $due = app(ConfirmationService::class)->dueQuery()->count();
            $restart = Confirmation::where('status', ConfirmationStatus::Due->value)->where('due_on', '<=', today()->addDays((int) Setting::get('hr_confirmation_notice_days', 60))->toDateString())->count();
            $reported = Confirmation::where('status', ConfirmationStatus::Reported->value)->count();
            $parts = array_filter([
                $due ? $due.' officer(s) due for confirmation, not yet started' : null,
                $restart ? $restart.' confirmation(s) due again after probation was extended' : null,
                $reported ? $reported.' confirmation report(s) in, waiting for HR\'s recommendation' : null,
            ]);
            if ($parts) {
                foreach (AppraisalAccess::managers() as $user) {
                    $user->notify(new OfficeNotice('Confirmation of appointment: action due', implode('. ', $parts).'.', 'hr.confirmations.index', ['status' => 'mine'], 'Confirmation'));
                    $sent++;
                }
            }
        }
        $waiting = Confirmation::where('status', ConfirmationStatus::Recommended->value)->where('recommended_at', '<', WorkingDays::overdueCutoff(self::EC_WAIT_DAYS))->count();
        if ($waiting && ($approver = ConfirmationAccess::approver())) {
            $approver->notify(new OfficeNotice('Confirmation of appointment waiting for your decision', $waiting.' confirmation(s) recommended by HR are waiting for you.',
                'hr.confirmations.index', ['status' => 'mine'], 'Confirmation'));
            $sent++;
        }

        return $sent;
    }
}
