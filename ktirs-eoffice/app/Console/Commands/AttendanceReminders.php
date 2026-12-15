<?php

namespace App\Console\Commands;

use App\Models\AttendanceException;
use App\Models\AttendanceOutsideDuty;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\AttendanceAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Working days: reminds officers once of explanations due today, tells HR of explanations waiting for a
 * decision and of explanations not given in time, and chases heads for outside duty waiting more than a day.
 */
class AttendanceReminders extends Command
{
    protected $signature = 'attendance:reminders';

    protected $description = 'Remind officers to explain, HR to decide, and heads to confirm outside duty';

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $sent = 0;

        // Officers: explanations due today, once each
        $due = AttendanceException::where('status', 'open')->whereDate('explain_by', today()->toDateString())->whereNull('reminded_at')->with('staff.user')->get();
        foreach ($due->groupBy('staff_record_id') as $items) {
            $user = $items->first()->staff?->user;
            if ($user?->is_active) {
                Notification::send($user, new OfficeNotice('Explain your attendance today',
                    $items->map(fn ($e) => $e->detail().' on '.$e->work_date->format('j M'))->join('; ').'.', 'attendance.index', [], 'Attendance'));
                $sent++;
            }
            AttendanceException::whereKey($items->modelKeys())->update(['reminded_at' => now()]);
        }

        // HR: explained and waiting; not explained in time
        $explained = AttendanceException::where('status', 'explained')->count();
        $lapsed = AttendanceException::where('status', 'open')->whereDate('explain_by', '<', today()->toDateString())->count();
        if ($explained || $lapsed) {
            $detail = collect([$explained ? $explained.' explained, to decide' : null, $lapsed ? $lapsed.' not explained in time' : null])->filter()->join('; ').'.';
            foreach (AttendanceAccess::managers() as $manager) {
                Notification::send($manager, new OfficeNotice('Attendance exceptions', $detail, 'attendance.exceptions', [], 'Attendance'));
                $sent++;
            }
        }

        // Heads: outside duty waiting over a day
        $waiting = AttendanceOutsideDuty::where('status', 'pending')->where('created_at', '<', now()->subDay())->whereNotNull('confirmer_id')
            ->selectRaw('confirmer_id, count(*) as n')->groupBy('confirmer_id')->pluck('n', 'confirmer_id');
        foreach (User::active()->whereIn('id', $waiting->keys())->get() as $head) {
            Notification::send($head, new OfficeNotice('Official duty to confirm', $waiting[$head->id].' waiting for you to confirm.', 'attendance.outside', [], 'Attendance'));
            $sent++;
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
