<?php

namespace App\Console\Commands;

use App\Models\Agent;
use App\Models\AgentNotification;
use App\Models\Lead;
use App\Services\AgentNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendFollowUpRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notifications:send-follow-up-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send daily follow-up reminder notifications (DB + FCM) to active agents with due or overdue leads.';

    /**
     * Execute the console command.
     */
    public function handle(AgentNotificationService $notificationService): int
    {
        $today = Carbon::today()->toDateString();

        $leadsByAgent = Lead::query()
            ->whereDate('follow_up_date', '<=', $today)
            ->whereNotIn('status', [Lead::STATUS_CONVERTED, Lead::STATUS_NOT_INTERESTED])
            ->whereHas('agent', fn ($q) => $q->active())
            ->with('agent')
            ->get()
            ->groupBy('agent_id');

        $sentCount = 0;

        foreach ($leadsByAgent as $agentId => $leads) {
            /** @var Agent|null $agent */
            $agent = $leads->first()?->agent;
            if (! $agent) {
                continue;
            }

            $alreadySentToday = AgentNotification::query()
                ->where('agent_id', $agent->id)
                ->where('type', 'lead_follow_up_reminder')
                ->whereDate('created_at', $today)
                ->exists();

            if ($alreadySentToday) {
                continue;
            }

            $dueTodayCount = $leads->filter(fn (Lead $l): bool => $l->follow_up_date && Carbon::parse($l->follow_up_date)->isToday())->count();
            $overdueCount = $leads->count() - $dueTodayCount;

            $parts = [];
            if ($dueTodayCount > 0) {
                $parts[] = "{$dueTodayCount} due today";
            }
            if ($overdueCount > 0) {
                $parts[] = "{$overdueCount} overdue";
            }

            $firstLead = $leads->first();
            $title = 'Lead Follow-up Reminder';
            $body = 'You have '.implode(' and ', $parts)." lead follow-up(s). Next: {$firstLead->name} ({$firstLead->mobile}).";

            $notificationService->notify(
                agent: $agent,
                category: AgentNotification::CATEGORY_LEADS,
                type: 'lead_follow_up_reminder',
                title: $title,
                body: $body,
                entityType: 'lead',
                entityId: $leads->count() === 1 ? (int) $firstLead->id : null,
                linkRoute: $leads->count() === 1 ? "/leads/{$firstLead->id}" : '/leads',
                webLink: route('agent.leads.index'),
                meta: $overdueCount > 0 ? 'OVERDUE' : 'DUE TODAY',
                data: [
                    'due_today' => $dueTodayCount,
                    'overdue' => $overdueCount,
                ],
                allowSelfNotification: true
            );

            $sentCount++;
        }

        $this->info("Dispatched follow-up reminders to {$sentCount} agent(s).");

        return self::SUCCESS;
    }
}
