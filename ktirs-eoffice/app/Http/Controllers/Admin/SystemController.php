<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Services\System\BackupService;
use App\Services\System\SystemHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Admin → Backups and Admin → System health (administrators who manage settings).
 * "Back up now" only asks for a backup: the scheduler makes it within a minute, so a large
 * backup is not cut off by the web request's time limit. Downloads need the password again
 * and are recorded in the audit log.
 */
class SystemController extends Controller
{
    public function backups(): View
    {
        return view('admin.system.backups', [
            'backups' => BackupService::list(),
            'status' => BackupService::status(),
            'requested' => BackupService::requested(),
            'encrypted' => filled(config('eoffice.backup_password')),
            'copyTo' => config('eoffice.backup_copy_to'),
            'keepDays' => (int) config('eoffice.backup_keep_days', 14),
        ]);
    }

    public function requestBackup(Request $request): RedirectResponse
    {
        if (BackupService::requested()) {
            return back()->with('warning', 'A backup has already been asked for. It starts within a minute.');
        }
        BackupService::request($request->user()->name);
        activity('admin')->causedBy($request->user())->event('backup_requested')
            ->withProperties(['ip' => $request->ip()])->log('Asked for a backup');

        return back()->with('status', 'Backup asked for. It starts within a minute and can take several minutes: refresh this page to see it.');
    }

    public function download(Request $request, string $name): BinaryFileResponse
    {
        $backup = collect(BackupService::list())->firstWhere('name', $name);
        abort_unless($backup, 404);
        activity('admin')->causedBy($request->user())->event('backup_downloaded')
            ->withProperties(['file' => $name, 'size' => $backup['size'], 'ip' => $request->ip()])->log('Downloaded a backup');

        return response()->download($backup['path'], $name, ['Content-Type' => 'application/zip']);
    }

    public function health(SystemHealth $health): View
    {
        $checks = $health->checks();

        return view('admin.system.health', [
            'groups' => collect($checks)->groupBy('group'),
            'overall' => SystemHealth::overall($checks),
            'counts' => collect($checks)->countBy('status'),
            'sms' => [
                'enabled' => (bool) config('eoffice.sms.enabled', true),
                'driver' => (string) config('eoffice.sms.driver', 'log'),
                'opted_in' => User::where('is_active', true)->where('sms_alerts', true)->count(),
                'recent' => SmsMessage::with('user')->latest('id')->limit(15)->get(),
                'failed_week' => SmsMessage::where('status', 'failed')->where('created_at', '>=', now()->subWeek())->count(),
            ],
        ]);
    }

    /** Sends a test text to the administrator's own phone, to check the SMS gateway. */
    public function testSms(Request $request, SmsSender $sender): RedirectResponse
    {
        $user = $request->user();
        if (SmsSender::normalise($user->phone) === null) {
            return back()->withErrors(['sms' => 'Put a valid phone number on your profile first.']);
        }
        $message = $sender->send($user, (string) $user->phone, 'KTIRS e-Office: this is a test text sent from System health at '.now()->format('H:i, j M Y').'.');
        activity('system')->causedBy($user)->withProperties(['status' => $message->status])->log('Sent a test text message');

        if ($message->status === 'failed') {
            return back()->withErrors(['sms' => 'The test text failed: '.$message->error]);
        }

        return back()->with('status', $message->status === 'sent'
            ? 'Test text sent to '.$message->to.' through the SMS gateway.'
            : 'Test text written to the log (the SMS driver is "log", so nothing left the server).');
    }
}
