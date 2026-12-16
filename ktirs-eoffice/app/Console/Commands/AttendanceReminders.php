<?php

namespace App\Console\Commands;

use App\Models\AttendanceDevice;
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
 * Tells ICT and HR of fingerprint clocks waiting for approval or not heard from for over two hours.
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
        // ICT and HR: fingerprint clocks waiting for approval, or silent (once a day each)
        $pending = AttendanceDevice::where('status', 'pending')->count();
        $silent = AttendanceDevice::active()->get()->filter(fn ($d) => $d->isSilent() && (! $d->reminded_at || $d->reminded_at->lt(today())));
        if ($pending || $silent->isNotEmpty()) {
            $detail = collect([
                $pending ? $pending.' new device(s) waiting for approval' : null,
                $silent->isNotEmpty() ? 'not heard from: '.$silent->map(fn ($d) => $d->name.' (since '.($d->last_seen_at?->format('j M H:i') ?? 'never').')')->join(', ') : null,
            ])->filter()->join('; ').'. Staff using a silent clock are still recorded on it; check its network, or upload its USB file.';
            foreach (AttendanceAccess::deviceKeepers() as $keeper) {
                Notification::send($keeper, new OfficeNotice('Fingerprint clocks', $detail, 'attendance.devices.index', [], 'Attendance'));
                $sent++;
            }
            AttendanceDevice::whereKey($silent->modelKeys())->update(['reminded_at' => now()]);
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
