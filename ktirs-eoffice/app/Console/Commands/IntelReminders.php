<?php

namespace App\Console\Commands;

use App\Models\IntelCase;
use App\Models\IntelEscalation;
use App\Models\IntelTip;
use App\Models\Setting;
use App\Notifications\OfficeNotice;
use App\Services\Intel\IntelService;
use App\Support\IntelAccess;
use App\Support\WorkingDays;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Working days: the head of Intelligence & Investigation is told of information not dealt with in time; the lead
 * and the head of cases past their target date (at most once a week each); and anyone with an escalation not
 * acknowledged in time. Notices carry numbers only.
 */
class IntelReminders extends Command
{
    protected $signature = 'intel:reminders';

    protected $description = 'Remind Intelligence & Investigation of information waiting, cases past target and escalations not acknowledged';

    public function handle(IntelService $intel): int
    {
        if (! WorkingDays::isWorkingDay(today())) {
            return self::SUCCESS;
        }
        $sent = 0;

        $tipCutoff = WorkingDays::overdueCutoff((int) Setting::get('intel_tip_days', 2));
        $tips = IntelTip::where('status', 'received')->where('created_at', '<', $tipCutoff)
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhereDate('reminded_at', '<', today()->toDateString()))->get();
        if ($tips->isNotEmpty() && ($to = $intel->tipHandlers())) {
            Notification::send($to, new OfficeNotice($tips->count().' information '.($tips->count() === 1 ? 'item' : 'items').' waiting',
                'Information not yet dealt with: '.$tips->pluck('number')->take(6)->join(', ').'.', 'intelligence.tips.index', [], 'Intelligence'));
            IntelTip::whereKey($tips->modelKeys())->update(['reminded_at' => now()]);
            $sent++;
        }

        $cases = IntelCase::with('lead')->whereIn('status', ['open', 'investigating'])->whereDate('target_on', '<', today()->toDateString())
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subDays(6)))->get();
        foreach ($cases as $case) {
            $to = collect([$case->lead])->merge($intel->managers($case)->reject(fn ($u) => $u->isEc()))->filter(fn ($u) => $u && $u->is_active && IntelAccess::seesCase($u, $case))->unique('id');
            if ($to->isNotEmpty()) {
                Notification::send($to, new OfficeNotice('Intelligence case past its target date', 'Case '.$case->number.'.', 'intelligence.cases.show', ['case' => $case->id], $case->number));
                $sent++;
            }
            $case->forceFill(['reminded_at' => now()])->saveQuietly();
        }

        $escCutoff = WorkingDays::overdueCutoff((int) Setting::get('intel_escalation_days', 5));
        $escalations = IntelEscalation::with('intelCase', 'toUser')->where('status', 'sent')->whereNotNull('to_user_id')->where('created_at', '<', $escCutoff)
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhereDate('reminded_at', '<', today()->toDateString()))->get();
        foreach ($escalations as $e) {
            if ($e->toUser?->is_active) {
                Notification::send($e->toUser, new OfficeNotice('Escalation waiting for you', 'Case '.$e->intelCase->number.'.', 'intelligence.cases.show', ['case' => $e->intel_case_id], $e->intelCase->number));
                $sent++;
            }
            $e->forceFill(['reminded_at' => now()])->saveQuietly();
        }

        $this->info("{$sent} reminder(s) sent.");

        return self::SUCCESS;
    }
}
