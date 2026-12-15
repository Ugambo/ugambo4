<?php

namespace App\Console\Commands;

use App\Enums\PrCampaignStatus;
use App\Enums\PressReleaseStatus;
use App\Enums\PrRequestStatus;
use App\Models\MediaCoverage;
use App\Models\PrCalendarItem;
use App\Models\PrCampaign;
use App\Models\PressRelease;
use App\Models\PrRequest;
use App\Models\Setting;
use App\Notifications\OfficeNotice;
use App\Support\HrAccess;
use App\Support\PrAccess;
use App\Support\WorkingDays;
use Illuminate\Console\Command;

/**
 * Weekday mornings. Tells each PR officer what is on the publication calendar for them tomorrow (and anything past
 * not recorded); tells Public Relations of requests not taken up in time, approved releases not yet issued, stories
 * needing a response and campaign reports due; tells approvers of press releases and campaigns waiting for them.
 */
class PrReminders extends Command
{
    protected $signature = 'pr:reminders';

    protected $description = 'Daily reminders for Public Relations: calendar, requests, releases, coverage and campaign reports';

    public function handle(): int
    {
        $sent = 0;
        $tomorrow = WorkingDays::add(today(), 1)->toDateString();

        $items = PrCalendarItem::where('status', 'planned')->whereNotNull('assigned_to')
            ->where(fn ($q) => $q->whereBetween('happens_on', [today()->addDay()->toDateString(), $tomorrow])->orWhere('happens_on', '<', today()->toDateString()))
            ->with('assignee')->orderBy('happens_on')->get()->groupBy('assigned_to');
        foreach ($items as $list) {
            $officer = $list->first()->assignee;
            if (! $officer?->is_active) {
                continue;
            }
            $late = $list->filter->isLate()->count();
            $next = $list->reject->isLate();
            $text = trim(($next->isNotEmpty() ? 'Coming up: '.$next->map(fn ($i) => $i->happens_on->format('D j M').($i->time ? ' '.$i->time : '').', '.$i->title)->implode('; ').'. ' : '')
                .($late ? "{$late} past item(s) not yet recorded as done or cancelled." : ''));
            $officer->notify(new OfficeNotice('Publication calendar', $text, 'pr.calendar.index'));
            $sent++;
        }

        $days = (int) Setting::get('pr_request_days', 2);
        $lines = array_filter([
            ($n = PrRequest::where('status', PrRequestStatus::New->value)->where('created_at', '<', WorkingDays::overdueCutoff($days))->count()) ? "{$n} request(s) from units not taken up within {$days} working day(s)." : null,
            ($n = PressRelease::where('status', PressReleaseStatus::Approved->value)->count()) ? "{$n} approved press release(s) not yet recorded as issued." : null,
            ($n = MediaCoverage::where('response_status', 'needed')->count()) ? "{$n} media ".($n === 1 ? 'story is' : 'stories are').' waiting for a response.' : null,
            ($n = PrCampaign::where('status', PrCampaignStatus::Approved->value)->where('ends_on', '<', today()->subDays((int) Setting::get('campaign_report_days', 14))->toDateString())->count())
                ? "{$n} campaign(s) ended more than ".Setting::get('campaign_report_days', 14).' days ago without a report.' : null,
        ]);
        if ($lines) {
            foreach (PrAccess::officers() as $officer) {
                $officer->notify(new OfficeNotice('Public Relations: waiting', implode(' ', $lines), 'pr.requests.index'));
                $sent++;
            }
        }

        $waiting = PressRelease::where('status', PressReleaseStatus::Submitted->value)->where('submitted_at', '<', now()->subDay())->with('approver')->get()->groupBy('approver_id');
        foreach ($waiting as $list) {
            if ($approver = $list->first()->approver) {
                $approver->notify(new OfficeNotice('Press releases waiting for you', $list->count().' press release(s) have waited more than a day for your approval: '.$list->pluck('title')->implode('; '), 'pr.releases.index', ['status' => 'to_me']));
                $sent++;
            }
        }
        $campaigns = PrCampaign::where('status', PrCampaignStatus::Submitted->value)->where('submitted_at', '<', now()->subDays(2))->count();
        if ($campaigns && ($ec = HrAccess::chairman())) {
            $ec->notify(new OfficeNotice('Campaigns waiting for you', "{$campaigns} publicity campaign(s) have waited more than two days for your approval.", 'pr.campaigns.index', ['status' => 'submitted']));
            $sent++;
        }

        $this->info("Sent {$sent} notice(s).");

        return self::SUCCESS;
    }
}
