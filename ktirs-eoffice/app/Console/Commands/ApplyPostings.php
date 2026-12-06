<?php

namespace App\Console\Commands;

use App\Services\Hr\PostingService;
use Illuminate\Console\Command;

class ApplyPostings extends Command
{
    protected $signature = 'hr:apply-postings';

    protected $description = 'Apply postings and redeployments whose effective date has come';

    public function handle(PostingService $postings): int
    {
        $count = $postings->applyDue();
        $this->info("{$count} posting(s) applied.");

        return self::SUCCESS;
    }
}
