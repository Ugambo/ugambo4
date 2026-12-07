<?php

namespace App\Console\Commands;

use App\Services\System\SystemHealth;
use Illuminate\Console\Command;

/** Checks the server is ready for live use (run after installing or upgrading). Exits 1 if anything fails. */
class SystemCheck extends Command
{
    protected $signature = 'eoffice:check';

    protected $description = 'Check the server set-up, scheduler, backups and accounts';

    public function handle(SystemHealth $health): int
    {
        $checks = $health->checks();
        $mark = ['ok' => '<info>OK  </info>', 'warn' => '<comment>WARN</comment>', 'fail' => '<error>FAIL</error>'];
        $group = null;
        foreach ($checks as $c) {
            if ($c['group'] !== $group) {
                $this->newLine();
                $this->line('<options=bold>'.($group = $c['group']).'</>');
            }
            $this->line('  '.$mark[$c['status']].'  '.str_pad($c['name'], 28).$c['detail']);
        }
        $overall = SystemHealth::overall($checks);
        $this->newLine();
        $this->line($overall === 'ok' ? '<info>All checks passed.</info>' : ($overall === 'warn' ? '<comment>Some warnings: see above.</comment>' : '<error>Some checks failed: fix them before go-live.</error>'));

        return $overall === 'fail' ? self::FAILURE : self::SUCCESS;
    }
}
