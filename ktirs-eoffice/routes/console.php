<?php

use App\Services\System\BackupService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
| One cron entry runs everything (see DEPLOY.md):
|   * * * * * cd /home/USER/eoffice && php artisan schedule:run >> /dev/null 2>&1
*/

// Process queued emails/notifications for up to ~50 seconds each minute, then exit.
// No long-running worker is needed on shared hosting.
Schedule::command('queue:work --queue=default --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(5);

// Reading the text of attachments (OCR of a scan can take minutes) has a worker of
// its own, in the background, so emails never wait behind it.
Schedule::command('queue:work --queue=text --stop-when-empty --tries=2 --max-time=50 --timeout=600')
    ->everyMinute()
    ->withoutOverlapping(15)
    ->runInBackground();

// Daily reminder of overdue items (working days only)
Schedule::command('eoffice:overdue-reminders')->weekdays()->at('07:30');

// Housekeeping
Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('model:prune')->daily();

// HR: postings take effect on their date; monthly retirement notice to HR
Schedule::command('hr:apply-postings')->dailyAt('00:15');
Schedule::command('hr:retirement-reminders')->monthlyOn(1, '08:00');

// Files kept past their return date
Schedule::command('files:overdue-reminders')->weekdays()->at('07:40');

// Revenue: offices whose monthly collection return is past its due date
Schedule::command('revenue:late-reminders')->weekdays()->at('07:50');
Schedule::command('revenue:remittance-reminders')->weekdays()->at('07:54');

// Tax audit: responses and records overdue, enforcement follow-ups due
Schedule::command('taxaudit:reminders')->weekdays()->at('07:55');
Schedule::command('roadtax:reminders')->weekdays()->at('08:05');
Schedule::command('taxadmin:reminders')->weekdays()->at('08:10');
Schedule::command('taxpayerservice:reminders')->weekdays()->at('08:15');
Schedule::command('ict:reminders')->weekdays()->at('08:20');
Schedule::command('transport:reminders')->weekdays()->at('08:25');
Schedule::command('legal:reminders')->weekdays()->at('08:30');
Schedule::command('internal-audit:reminders')->weekdays()->at('08:40');
Schedule::command('procurement:reminders')->weekdays()->at('08:45');
Schedule::command('discipline:reminders')->weekdays()->at('08:50');
Schedule::command('training:reminders')->weekdays()->at('08:55');
Schedule::command('hr:career-reminders')->weekdays()->at('08:58');
Schedule::command('records:reminders')->mondays()->at('09:12');
Schedule::command('meetings:reminders')->weekdays()->at('07:45');
Schedule::command('correspondence:reminders')->weekdays()->at('07:35');
Schedule::command('diary:programme')->weekdays()->at('07:10');
Schedule::command('travel:reminders')->weekdays()->at('08:35');
Schedule::command('pr:reminders')->weekdays()->at('09:02');
Schedule::command('security:reminders')->weekdays()->at('08:17');
Schedule::command('ntr:reminders')->weekdays()->at('09:06');
Schedule::command('planning:reminders')->weekdays()->at('09:08');
// Attendance: reminders in the morning; each working day is closed after hours (absences marked, exceptions raised)
Schedule::command('intel:reminders')->weekdays()->at('08:47');
Schedule::command('directives:reminders')->weekdays()->at('08:52');
Schedule::command('attendance:reminders')->weekdays()->at('09:10');
Schedule::command('attendance:close-day')->weekdays()->at('17:35')->withoutOverlapping(30);
// After the key return time in Settings (18:00 by default)
Schedule::command('security:reminders --keys')->weekdays()->at('18:40');

// Backups: nightly, and within a minute of "Back up now" (Admin → Backups); old ones are deleted after the days to keep
Schedule::command('eoffice:backup')->dailyAt('01:30')->withoutOverlapping(120);
Schedule::command('eoffice:backup --note="Asked for in Admin → Backups"')->everyMinute()->withoutOverlapping(120)
    ->when(fn () => BackupService::takeRequest() !== null);

// The scheduler's heartbeat, shown in Admin → System health
Schedule::call(fn () => Cache::forever('eoffice:scheduler_heartbeat', now()->timestamp))->everyMinute()->name('scheduler-heartbeat');
