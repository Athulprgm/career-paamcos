<?php

namespace App\Console\Commands;

use App\Models\Agent;
use App\Models\AgentNotification;
use App\Services\AgentNotificationService;
use App\Services\FcmService;
use Illuminate\Console\Command;

class TestPushNotificationCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notifications:test-push {agent? : Agent numeric ID or Agent Code (defaults to active agents with device tokens)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send a diagnostic test push notification (DB + FCM) to an agent and display delivery status.';

    /**
     * Execute the console command.
     */
    public function handle(AgentNotificationService $notificationService, FcmService $fcmService): int
    {
        $identifier = $this->argument('agent');

        if ($identifier !== null) {
            $agent = Agent::query()
                ->where('id', $identifier)
                ->orWhere('agent_id', $identifier)
                ->orWhere('member_code', $identifier)
                ->first();

            if (! $agent) {
                $this->error("Agent '{$identifier}' not found.");

                return self::FAILURE;
            }

            $agents = collect([$agent]);
        } else {
            $agents = Agent::query()
                ->whereHas('deviceTokens', fn ($q) => $q->where('is_active', true))
                ->get();

            if ($agents->isEmpty()) {
                $this->warn('No agents with active FCM device tokens found. Pass an agent ID or code to test DB notification creation.');

                return self::SUCCESS;
            }
        }

        foreach ($agents as $agent) {
            $title = 'Pristine Agro Test Notification';
            $body = "Test push sent to {$agent->name} ({$agent->agent_id}) at ".now()->format('h:i A').'.';

            $notification = $notificationService->notify(
                agent: $agent,
                category: AgentNotification::CATEGORY_BRANCH_NOTICES,
                type: 'test_push',
                title: $title,
                body: $body,
                linkRoute: '/notifications',
                webLink: route('agent.notifications'),
                meta: 'TEST',
                sendPush: false,
                allowSelfNotification: true
            );

            $diag = $fcmService->sendDiagnosticPush(
                agent: $agent,
                title: $title,
                body: $body,
                data: [
                    'notification_id' => (string) ($notification?->id ?? ''),
                    'category' => AgentNotification::CATEGORY_BRANCH_NOTICES,
                    'type' => 'test_push',
                    'link_route' => '/notifications',
                ],
                allowSelfNotification: true
            );

            if ($notification && $diag['sent_count'] > 0) {
                $notification->updateQuietly(['pushed_at' => now()]);
            }

            $this->info("Agent: {$agent->name} ({$agent->agent_id})");
            $this->line(' - DB Notification ID: '.$notification->id);
            $this->line(' - FCM Configured: '.($diag['configured'] ? 'YES' : 'NO'));
            $this->line(' - Active Tokens: '.$diag['token_count']);
            $this->line(' - Pushes Sent: '.$diag['sent_count']);

            foreach ($diag['errors'] as $err) {
                $this->warn(' - Note: '.$err);
            }

            if (! $diag['configured']) {
                $this->line(' - Expected credentials file: '.$fcmService->getExpectedCredentialsPath());
            }
        }

        return self::SUCCESS;
    }
}
