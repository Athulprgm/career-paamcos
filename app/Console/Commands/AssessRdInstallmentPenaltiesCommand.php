<?php

namespace App\Console\Commands;

use App\Services\RdInstallmentPenaltyService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class AssessRdInstallmentPenaltiesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'deposits:assess-rd-penalties {--date= : Assessment date (YYYY-MM-DD), defaults to today}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Idempotently assess overdue RD installment penalties after the configured 15-day grace period.';

    /**
     * Execute the console command.
     */
    public function handle(RdInstallmentPenaltyService $penaltyService): int
    {
        $asOf = $this->option('date')
            ? Carbon::parse((string) $this->option('date'))->startOfDay()
            : Carbon::today();

        $result = $penaltyService->assessAllOverdueRdInstallments($asOf);

        $this->info(sprintf(
            'RD Penalty Assessment (%s): scanned %d active RD deposit(s), assessed %d new penalty record(s), total ₹%s.',
            $asOf->toDateString(),
            $result['deposits_scanned'],
            $result['penalties_assessed'],
            $result['total_amount']
        ));

        return self::SUCCESS;
    }
}
