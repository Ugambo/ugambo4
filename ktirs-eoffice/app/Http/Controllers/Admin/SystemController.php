<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
        ]);
    }
}
