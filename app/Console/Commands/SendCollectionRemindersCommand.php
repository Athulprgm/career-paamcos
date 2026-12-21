<?php

namespace App\Console\Commands;

use App\Models\Agent;
use App\Models\AgentNotification;
use App\Models\CollectionCustomerAssignment;
use App\Models\DepositCollection;
use App\Services\AgentNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendCollectionRemindersCommand extends Command
{
    protected $signature = 'pigmi:send-collection-reminders';

    protected $description = 'Send upcoming collection reminders and overdue installment alerts to assigned collection agents';

    public function handle(AgentNotificationService $notificationService): int
    {
        $today = Carbon::today();
        $upcomingDate = Carbon::today()->addDays(2);

        $activeAssignments = CollectionCustomerAssignment::with(['agent', 'customer'])
            ->where('is_active', true)
            ->get()
            ->groupBy('agent_id');

        $sentCount = 0;

        foreach ($activeAssignments as $agentId => $assignments) {
            $agent = Agent::with('pigmiSetting')->find($agentId);
            if (! $agent || ! $agent->isActive() || ! $agent->isPigmiEnabled()) {
                continue;
            }

            $customerIds = $assignments->pluck('customer_id')->unique()->all();

            $overdueInstallments = DepositCollection::with('customer')
                ->whereIn('customer_id', $customerIds)
                ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
                ->whereDate('due_date', '<', $today->toDateString())
                ->get();

            if ($overdueInstallments->isNotEmpty()) {
                $totalOverdue = round((float) $overdueInstallments->sum(fn ($c) => $c->outstanding_amount), 2);
                $count = $overdueInstallments->count();
                $alreadySent = AgentNotification::where('agent_id', $agent->id)
                    ->where('type', 'overdue_installment_alert')
                    ->whereDate('created_at', $today->toDateString())
                    ->exists();

                if (! $alreadySent && $totalOverdue > 0) {
                    $notificationService->notify(
                        agent: $agent,
                        category: AgentNotification::CATEGORY_PIGMI,
                        type: 'overdue_installment_alert',
                        title: "Overdue Installments Alert ({$count})",
                        body: "You have {$count} overdue deposit installment(s) totaling ₹".number_format($totalOverdue, 2).' for your assigned customers.',
                        linkRoute: '/pigmi'
                    );
                    $sentCount++;
                }
            }

            $upcomingInstallments = DepositCollection::whereIn('customer_id', $customerIds)
                ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
                ->whereBetween('due_date', [$today->toDateString(), $upcomingDate->toDateString()])
                ->get();

            if ($upcomingInstallments->isNotEmpty()) {
                $totalUpcoming = round((float) $upcomingInstallments->sum(fn ($c) => $c->outstanding_amount), 2);
                $count = $upcomingInstallments->count();
                $alreadySent = AgentNotification::where('agent_id', $agent->id)
                    ->where('type', 'upcoming_collection_reminder')
                    ->whereDate('created_at', $today->toDateString())
                    ->exists();

                if (! $alreadySent && $totalUpcoming > 0) {
                    $notificationService->notify(
                        agent: $agent,
                        category: AgentNotification::CATEGORY_PIGMI,
                        type: 'upcoming_collection_reminder',
                        title: "Upcoming Collection Reminder ({$count})",
                        body: "{$count} deposit installment(s) totaling ₹".number_format($totalUpcoming, 2).' are due within the next 2 days.',
                        linkRoute: '/pigmi'
                    );
                    $sentCount++;
                }
            }
        }

        $this->info("Dispatched {$sentCount} collection reminder/alert notification(s).");

        return self::SUCCESS;
    }
}
