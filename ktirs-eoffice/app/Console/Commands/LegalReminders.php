<?php

namespace App\Console\Commands;

use App\Models\LegalAdviceRequest;
use App\Models\LegalAgreement;
use App\Models\LegalHearing;
use App\Models\LegalMatter;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\ExpiryState;
use App\Support\LegalAccess;
use App\Support\WorkingDays;
use Illuminate\Console\Command;

/**
 * Working days: tells each counsel of their sittings on the next working day (and on Mondays,
 * the week's), past sittings not yet recorded, and matters in court with no date; tells Legal's
 * managers of referrals from Tax Audit still without a matter and requests for advice not yet
 * assigned; tells the officer (and the managers) of advice overdue; and tells Legal and the head
 * of the department responsible of agreements ending (at the notice period, then 30, 14, 7 and 1
 * day before, on the day, and on Mondays once ended). One notice per person.
 */
class LegalReminders extends Command
{
    protected $signature = 'legal:reminders';

    protected $description = 'Remind Legal Services of court dates, advice due, referrals and agreements ending';

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $lines = [];
        $team = LegalAccess::team();
        $managers = LegalAccess::managers()->pluck('id');
        $counselOf = fn (LegalMatter $m) => $m->counsel_id && $m->counsel?->is_active ? [$m->counsel_id] : $managers->all();

        $nextDay = WorkingDays::add(today(), 1)->toDateString();
        $until = today()->isMonday() ? today()->addDays(6)->toDateString() : $nextDay;
        foreach (LegalHearing::upcoming()->where('sits_on', '>', today()->toDateString())->where('sits_on', '<=', $until)->with('matter.counsel')->get() as $h) {
            if (! $h->matter->status->isOpen()) {
                continue;
            }
            foreach ($counselOf($h->matter) as $id) {
                $lines[$id]['court'][] = $h->sits_on->format('D j M').': '.$h->matter->title.' ('.$h->business.', '.$h->matter->court.')';
            }
        }
        foreach (LegalHearing::unrecorded()->with('matter.counsel')->get() as $h) {
            if ($h->matter->status->isOpen()) {
                foreach ($counselOf($h->matter) as $id) {
                    $lines[$id]['unrecorded'][] = $h->matter->number;
                }
            }
        }
        if (today()->isMonday()) {
            foreach (LegalMatter::withoutDate()->with('counsel')->get() as $m) {
                foreach ($counselOf($m) as $id) {
                    $lines[$id]['nodate'][] = $m->number;
                }
            }
        }

        $days = (int) Setting::get('legal_referral_days', 5);
        $waiting = LegalAccess::auditReferrals()->get()->filter(fn ($c) => WorkingDays::between($c->referred_on, today()) >= $days)->count()
            + LegalAccess::enforcementReferrals()->get()->filter(fn ($c) => WorkingDays::between($c->updated_at, today()) >= $days)->count();
        $unassigned = LegalAdviceRequest::open()->whereNull('assigned_to')->count();
        foreach ($managers as $id) {
            if ($waiting) {
                $lines[$id]['referrals'] = $waiting;
            }
            if ($unassigned) {
                $lines[$id]['unassigned'] = $unassigned;
            }
        }
        foreach (LegalAdviceRequest::overdue()->get() as $a) {
            foreach (array_unique(array_merge($a->assigned_to ? [$a->assigned_to] : [], $managers->all())) as $id) {
                $lines[$id]['advice'][] = $a->number;
            }
        }

        $notice = LegalAgreement::noticeDays();
        foreach (LegalAgreement::active()->whereNotNull('ends_on')->with('directorate')->get() as $ag) {
            $d = ExpiryState::daysLeft($ag->ends_on);
            if (! in_array($d, [$notice, 30, 14, 7, 1, 0], true) && ! ($d < 0 && today()->isMonday())) {
                continue;
            }
            $text = $ag->title.' with '.$ag->counterparty.' ('.lcfirst($ag->stateLabel()).')';
            foreach ($team->pluck('id')->merge(array_filter([$ag->directorate?->head_user_id]))->unique() as $id) {
                $lines[$id]['agreements'][] = $text;
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['court']) ? 'In court: '.implode('; ', array_unique($l['court'])) : null,
                isset($l['unrecorded']) ? 'Record what happened at past sittings: '.implode(', ', array_unique($l['unrecorded'])) : null,
                isset($l['nodate']) ? 'In court with no next date: '.implode(', ', array_unique($l['nodate'])) : null,
                isset($l['advice']) ? 'Advice overdue: '.implode(', ', array_unique($l['advice'])) : null,
                isset($l['unassigned']) ? $l['unassigned'].' request(s) for advice not yet assigned' : null,
                isset($l['referrals']) ? $l['referrals'].' case(s) referred by Tax Audit still without a matter' : null,
                isset($l['agreements']) ? 'Agreements ending: '.implode('; ', array_unique($l['agreements'])) : null,
            ]);
            [$route, $params] = match (true) {
                isset($l['court']) => ['legal.reports', ['report' => 'diary']],
                isset($l['unrecorded']) => ['legal.matters.index', ['status' => 'unrecorded']],
                isset($l['advice']) => ['legal.advice.index', ['status' => 'overdue']],
                isset($l['unassigned']) => ['legal.advice.index', ['status' => 'unassigned']],
                isset($l['referrals']) => ['legal.referrals', []],
                isset($l['nodate']) => ['legal.matters.index', ['status' => 'nodate']],
                default => ['legal.agreements.index', ['status' => 'renew']],
            };
            $user->notify(new OfficeNotice('Legal: action due', implode('. ', $parts).'.', $route, $params, 'Legal Services'));
            $sent++;
        }
        $this->info("Sent {$sent} legal reminder(s).");

        return self::SUCCESS;
    }
}
