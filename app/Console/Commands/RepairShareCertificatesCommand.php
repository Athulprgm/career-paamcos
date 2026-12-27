<?php

namespace App\Console\Commands;

use App\Services\ShareManagementService;
use Illuminate\Console\Command;

class RepairShareCertificatesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'shares:repair-certificates {--dry-run : Report issues without modifying records}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Detect and repair missing, blank, or malformed share certificate numbers on approved share transactions.';

    /**
     * Execute the console command.
     */
    public function handle(ShareManagementService $shareService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $shareService->repairMissingOrMalformedCertificates($dryRun);

        $mode = $dryRun ? 'DRY RUN' : 'APPLIED';
        $this->info(sprintf(
            '[%s] Share Certificate Audit: checked %d approved transaction(s), %d missing/repaired, %d normalized.',
            $mode,
            $result['checked'],
            $result['repaired'],
            $result['normalized']
        ));

        return self::SUCCESS;
    }
}
