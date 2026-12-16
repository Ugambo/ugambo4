<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Legacy\LegacyImporter;
use App\Support\Roles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Phase 29: brings records across from the old KTIRS-DAS database (the `legacy` connection, LEGACY_DB_* in .env).
 * A trial run by default: add --commit to keep what it does. Safe to run again; what is already across is skipped.
 */
class LegacyImport extends Command
{
    protected $signature = 'legacy:import
        {--only= : Sections to run, comma-separated (structure, staff, logins, history, id_cards, leave, attendance, directives, tasks, memos, mail). Default: all}
        {--files= : Folder of the old system\'s uploads, for staff photos and attachments}
        {--map= : CSV file matching old units or departments to e-Office directorates (columns level, code, directorate, department)}
        {--by= : Staff ID of the administrator the import is recorded against (default: the first Super Admin)}
        {--passwords : With --commit, write the new logins\' temporary passwords to a CSV on the private disk for handing out}
        {--commit : Keep the changes. Without it, nothing is saved: a trial run that only reports}
        {--details : List every note, not just the first ten of each section}';

    protected $description = 'Bring staff, logins, ID cards, leave, attendance, directives, tasks, memos and letters across from the old KTIRS-DAS system';

    public function handle(LegacyImporter $importer): int
    {
        try {
            DB::connection('legacy')->getPdo();
        } catch (Throwable $e) {
            $this->error('Cannot reach the old database. Set LEGACY_DB_HOST, LEGACY_DB_DATABASE, LEGACY_DB_USERNAME and LEGACY_DB_PASSWORD in .env, then run php artisan config:clear.');

            return self::FAILURE;
        }
        if (! DB::connection('legacy')->getSchemaBuilder()->hasTable('staff')) {
            $this->error('The old database has no staff table: is LEGACY_DB_DATABASE the KTIRS-DAS database?');

            return self::FAILURE;
        }

        $sections = LegacyImporter::SECTIONS;
        if ($only = $this->option('only')) {
            $sections = array_values(array_filter(array_map('trim', explode(',', strtolower($only)))));
            if ($unknown = array_diff($sections, LegacyImporter::SECTIONS)) {
                $this->error('Unknown section(s): '.implode(', ', $unknown).'. Choose from: '.implode(', ', LegacyImporter::SECTIONS).'.');

                return self::FAILURE;
            }
        }
        if (($files = $this->option('files')) && ! is_dir($files)) {
            $this->error('The folder given with --files does not exist.');

            return self::FAILURE;
        }
        if (($map = $this->option('map')) && ! is_readable($map)) {
            $this->error('The map file given with --map cannot be read.');

            return self::FAILURE;
        }
        $by = $this->option('by')
            ? User::where('staff_id', $this->option('by'))->first()
            : User::role(Roles::SUPER_ADMIN)->where('is_active', true)->orderBy('id')->first();
        if (! $by) {
            $this->error($this->option('by') ? 'No login with that staff ID.' : 'No active Super Admin to record the import against: give one with --by.');

            return self::FAILURE;
        }

        $commit = (bool) $this->option('commit');
        $this->line($commit ? '<fg=yellow>Bringing records across (changes are kept).</>' : '<fg=cyan>Trial run: nothing is saved and no file is copied. Add --commit to keep the changes.</>');
        if (! $files) {
            $this->line('No --files folder given: staff photos and attachments are not copied.');
        }

        try {
            $result = $importer->run($by, $sections, $files ?: null, $map ?: null, $commit, (bool) $this->option('passwords'));
        } catch (Throwable $e) {
            $this->error('Stopped, nothing was saved: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $rows = [];
        foreach ($sections as $section) {
            $counts = $result['counts'][$section] ?? [];
            $rows[] = [LegacyImporter::SECTION_LABELS[$section], $counts ? collect($counts)->map(fn ($n, $k) => $n.' '.$k)->implode(', ') : 'nothing found'];
        }
        $this->table(['Section', $commit ? 'Done' : 'Would be done'], $rows);

        foreach ($sections as $section) {
            $notes = $result['notes'][$section] ?? [];
            if (! $notes) {
                continue;
            }
            $this->line('<options=bold>'.LegacyImporter::SECTION_LABELS[$section].'</>');
            $show = $this->option('details') ? $notes : array_slice($notes, 0, 10);
            foreach ($show as $note) {
                $this->line('  • '.$note);
            }
            if (count($notes) > count($show)) {
                $this->line('  … and '.(count($notes) - count($show)).' more (add --details to see all)');
            }
        }

        if ($result['left']) {
            $this->newLine();
            $this->line('<options=bold>Stays in the old system</> (not brought across; keep the old system read-only for reference):');
            foreach ($result['left'] as $table => $count) {
                $this->line('  • '.Str::headline($table).': '.$count);
            }
        }
        if ($result['passwords_file']) {
            $this->newLine();
            $this->warn('Temporary passwords for the new logins: storage/app/private/'.$result['passwords_file'].'. Print or hand them out, then delete the file.');
        } elseif ($commit && ($result['counts']['logins']['new'] ?? 0) > 0) {
            $this->newLine();
            $this->line('New logins have a random password nobody knows: ICT issues each person a temporary one (Admin → Users → Reset password), or run again with --passwords next time.');
        }

        return self::SUCCESS;
    }
}
