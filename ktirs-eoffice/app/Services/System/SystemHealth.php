<?php

namespace App\Services\System;

use App\Enums\Rank;
use App\Models\User;
use App\Services\Records\TextExtractor;
use App\Support\Roles;
use App\Support\TwoFactor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

/**
 * The checks behind Admin → System health and `php artisan eoffice:check`: is the server set up for
 * live use (environment, HTTPS, mail), are the scheduler and queue running, are backups being made,
 * is there disk space, and are accounts in order (demo users, two-step sign-in).
 * Each check: ['group', 'name', 'status' => ok|warn|fail, 'detail'].
 */
class SystemHealth
{
    /** @return array<int, array{group: string, name: string, status: string, detail: string}> */
    public function checks(): array
    {
        $c = [];
        $add = function (string $group, string $name, string $status, string $detail) use (&$c) {
            $c[] = compact('group', 'name', 'status', 'detail');
        };
        $live = app()->isProduction();

        // ---- Server set-up
        $add('Server', 'Environment', $live ? 'ok' : 'warn', $live ? 'production' : 'APP_ENV is "'.app()->environment().'": set it to production on the live server.');
        $add('Server', 'Debug mode', config('app.debug') ? ($live ? 'fail' : 'warn') : 'ok', config('app.debug') ? 'APP_DEBUG is on: error pages would show internal details. Set APP_DEBUG=false.' : 'off');
        $add('Server', 'Application key', filled(config('app.key')) ? 'ok' : 'fail', filled(config('app.key')) ? 'set' : 'APP_KEY is empty: run php artisan key:generate (once, and keep it: it decrypts stored secrets).');
        $https = str_starts_with((string) config('app.url'), 'https://');
        $add('Server', 'HTTPS', $https ? 'ok' : ($live ? 'fail' : 'warn'), $https ? config('app.url') : 'APP_URL is not https://: passwords would cross the network unprotected. Install an SSL certificate.');
        $add('Server', 'Secure cookies', config('session.secure') ? 'ok' : 'warn', config('session.secure') ? 'session cookie sent over HTTPS only' : 'Set SESSION_SECURE_COOKIE=true once the site runs on HTTPS.');
        $level = (string) (config('logging.channels.'.config('logging.default').'.level') ?? config('logging.channels.daily.level', 'debug'));
        $add('Server', 'Log level', $level === 'debug' && $live ? 'warn' : 'ok', 'LOG_LEVEL='.$level.($level === 'debug' && $live ? ': warning or error is enough on the live server.' : ''));
        $mailer = (string) config('mail.default');
        $add('Server', 'Email', in_array($mailer, ['log', 'array'], true) ? 'warn' : 'ok', in_array($mailer, ['log', 'array'], true) ? 'MAIL_MAILER='.$mailer.': emails are not sent. Set the mailbox (SMTP) details.' : 'sent with '.$mailer);
        $php = PHP_VERSION;
        $add('Server', 'PHP', version_compare($php, '8.2.0', '>=') ? 'ok' : 'fail', 'PHP '.$php.(version_compare($php, '8.2.0', '>=') ? '' : ': 8.2 or later is needed.'));
        $driver = DB::connection()->getDriverName();
        $needed = ['mbstring', 'openssl', 'fileinfo', 'gd', 'zip', 'dom', 'intl', 'pdo_'.($driver === 'mariadb' ? 'mysql' : $driver)];
        $missing = array_values(array_filter($needed, fn ($e) => ! extension_loaded($e)));
        $add('Server', 'PHP extensions', $missing ? 'fail' : 'ok', $missing ? 'Missing: '.implode(', ', $missing).' (enable them in cPanel → Select PHP Version).' : implode(', ', $needed));
        $notWritable = array_values(array_filter([storage_path('app'), storage_path('logs'), storage_path('framework'), base_path('bootstrap/cache')], fn ($d) => ! is_writable($d)));
        $add('Server', 'Folders writable', $notWritable ? 'fail' : 'ok', $notWritable ? 'Not writable: '.implode(', ', $notWritable) : 'storage and bootstrap/cache');
        $free = @disk_free_space(storage_path());
        $add('Server', 'Disk space', $free === false ? 'warn' : ($free < 500 * 1024 ** 2 ? 'fail' : ($free < 2 * 1024 ** 3 ? 'warn' : 'ok')),
            $free === false ? 'Cannot read the free space.' : Number::fileSize($free, 1).' free'.($free < 2 * 1024 ** 3 ? ': scans and backups need room. Free space or ask the host for more.' : ''));

        // ---- Scheduler, queue, backups
        $beat = Cache::get('eoffice:scheduler_heartbeat');
        $ago = $beat ? now()->timestamp - (int) $beat : null;
        $add('Jobs', 'Scheduler (cron)', $ago !== null && $ago <= 180 ? 'ok' : 'fail', $ago === null
            ? 'Has never run: add the cron entry (see DEPLOY.md). Without it no emails, reminders or backups go out.'
            : ($ago <= 180 ? 'last ran '.Carbon::createFromTimestamp($beat)->diffForHumans() : 'Last ran '.Carbon::createFromTimestamp($beat)->diffForHumans().': check the cron entry.'));
        $pending = DB::table('jobs')->where('queue', '!=', 'text')->count();
        $oldest = DB::table('jobs')->where('queue', '!=', 'text')->min('created_at');
        $stuck = $oldest && now()->timestamp - (int) $oldest > 600;
        $add('Jobs', 'Queue', $stuck ? 'warn' : 'ok', $pending.' waiting'.($stuck ? ', the oldest for '.Carbon::createFromTimestamp($oldest)->diffForHumans(null, true).': is the scheduler running?' : ''));
        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDays(7))->count();
        if (TextExtractor::enabled()) {
            $toRead = DB::table('jobs')->where('queue', 'text')->count();
            $tools = array_filter(['PDF reader' => TextExtractor::pdfAvailable(), 'OCR (Tesseract)' => TextExtractor::ocrAvailable()], fn ($ok) => ! $ok);
            $add('Jobs', 'Reading scans for search', $tools ? 'warn' : 'ok', ($tools
                ? implode(' and ', array_keys($tools)).' not installed: '.(isset($tools['OCR (Tesseract)']) && count($tools) === 1 ? 'typed PDFs and Word files are read, scanned pages are not' : 'attachments are not read').' (see DEPLOY.md). '
                : 'PDF reader and OCR installed. ').$toRead.' file(s) waiting to be read.');
        }
        $add('Jobs', 'Failed jobs (7 days)', $failed ? 'warn' : 'ok', $failed ? $failed.' failed (usually email). See storage/logs; retry with php artisan queue:retry all.' : 'none');

        $status = BackupService::status();
        $last = BackupService::list()[0] ?? null;
        if (! empty($status) && empty($status['ok'])) {
            $add('Backups', 'Last backup', 'fail', 'The last attempt failed ('.Carbon::parse($status['at'])->diffForHumans().'): '.($status['error'] ?? 'unknown error'));
        } elseif (! $last) {
            $add('Backups', 'Last backup', 'warn', 'No backup yet. It runs nightly at 01:30, or use "Back up now".');
        } else {
            $age = $last['created_at']->diffInHours(now());
            $add('Backups', 'Last backup', $age > 26 ? 'warn' : 'ok', $last['name'].', '.Number::fileSize($last['size'], 1).', '.$last['created_at']->diffForHumans());
        }
        $add('Backups', 'Encryption', filled(config('eoffice.backup_password')) ? 'ok' : 'warn', filled(config('eoffice.backup_password')) ? 'backups are encrypted (AES-256)' : 'Set EOFFICE_BACKUP_PASSWORD so copies taken off the server are unreadable without it (keep the password safe: without it a backup cannot be restored).');
        $add('Backups', 'Copy elsewhere', filled(config('eoffice.backup_copy_to')) ? 'ok' : 'warn', filled(config('eoffice.backup_copy_to'))
            ? 'also copied to '.config('eoffice.backup_copy_to') : 'Backups are only on this server. Download one each week (Admin → Backups) or set EOFFICE_BACKUP_COPY_TO.');

        // ---- Accounts
        $demo = User::active()->where('staff_id', 'like', 'DEMO-%')->count();
        $add('Accounts', 'Demo users', $demo && $live ? 'fail' : ($demo ? 'warn' : 'ok'), $demo ? $demo.' DEMO- accounts are active: deactivate them before go-live.' : 'none active');
        $admins = User::active()->role(Roles::SUPER_ADMIN)->count();
        $add('Accounts', 'Super Admins', $admins >= 2 ? 'ok' : 'warn', $admins.' active'.($admins < 2 ? ': have a second one, so ICT is not locked out if one is away.' : ''));
        $add('Accounts', 'Two-step sign-in', config('eoffice.two_factor_enforce') ? 'ok' : ($live ? 'fail' : 'warn'), config('eoffice.two_factor_enforce')
            ? 'required for '.(count(config('eoffice.two_factor_ranks', [])) >= count(Rank::cases()) ? 'everyone' : 'the ranks '.implode(', ', config('eoffice.two_factor_ranks', [])).' and Super Admins') : 'Not enforced. Set EOFFICE_TWO_FACTOR_ENFORCE=true (the default in production).');
        $without = User::active()->get()->filter(fn ($u) => TwoFactor::isExpectedOf($u) && ! TwoFactor::isOn($u))->count();
        $add('Accounts', 'Accounts without it', $without ? 'warn' : 'ok', $without ? $without.' account(s) that must use it have not set it up yet.' : 'all set up');

        return $c;
    }

    /** The worst status: fail, warn or ok. */
    public static function overall(array $checks): string
    {
        $s = array_column($checks, 'status');

        return in_array('fail', $s, true) ? 'fail' : (in_array('warn', $s, true) ? 'warn' : 'ok');
    }
}
