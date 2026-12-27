<?php

namespace App\Console\Commands;

use App\Services\MailDeliveryService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendScheduledMailRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mail:send-scheduled-reminders
        {--scheduled : Enforce configured automation enabled flag, frequency, send time, and once-per-day gate}
        {--date= : Override reference date (YYYY-MM-DD)}
        {--from= : Explicit period start date (YYYY-MM-DD)}
        {--to= : Explicit period end date (YYYY-MM-DD)}
        {--type=all : Reminder type to dispatch (all|due|overdue|maturity|digest)}
        {--force : Ignore duplicate-prevention logs for this run}
        {--dry-run : Preview counts without sending any emails}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Automatically send deposit due payment, overdue, maturity reminder emails and agent digests.';

    /**
     * Execute the console command.
     */
    public function handle(MailDeliveryService $mailDelivery): int
    {
        $isScheduled = (bool) $this->option('scheduled');
        $dateOption = $this->option('date');
        $fromOption = $this->option('from');
        $toOption = $this->option('to');
        $type = strtolower(trim((string) $this->option('type')));
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        if (! in_array($type, ['all', 'due', 'overdue', 'maturity', 'digest'], true)) {
            $this->error("Invalid --type '{$type}'. Allowed: all, due, overdue, maturity, digest.");

            return self::INVALID;
        }

        if (($fromOption && ! $toOption) || (! $fromOption && $toOption)) {
            $this->error('Both --from and --to must be provided together when targeting a custom period.');

            return self::INVALID;
        }

        $settings = $mailDelivery->getSettings();
        $tz = (string) $settings['timezone'];
        $referenceNow = $dateOption ? Carbon::parse((string) $dateOption, $tz) : Carbon::now($tz);

        if ($isScheduled && ! $mailDelivery->shouldRunScheduledNow($referenceNow)) {
            $this->line('Scheduled mail reminder run skipped (disabled, outside configured time window, or already completed today).');

            return self::SUCCESS;
        }

        $summary = $mailDelivery->processScheduledReminders(
            referenceDate: $referenceNow,
            type: $type,
            fromDate: $fromOption ? (string) $fromOption : null,
            toDate: $toOption ? (string) $toOption : null,
            force: $force,
            dryRun: $dryRun,
            isAutomaticSchedule: $isScheduled,
        );

        $prefix = $dryRun ? '[DRY RUN] ' : '';
        $this->info(sprintf(
            '%sMail reminders (%s): due=%d, overdue=%d, maturity=%d, digest=%d, skipped=%d, failed=%d.',
            $prefix,
            $summary['reference_date'],
            $summary['due_sent'],
            $summary['overdue_sent'],
            $summary['maturity_sent'],
            $summary['digest_sent'],
            $summary['skipped'],
            $summary['failed'],
        ));

        return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
