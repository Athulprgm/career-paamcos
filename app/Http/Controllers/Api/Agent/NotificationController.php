<?php

namespace App\Http\Controllers\Api\Agent;

use App\Models\Agent;
use App\Models\AgentDeviceToken;
use App\Models\AgentNotification;
use App\Services\AgentNotificationService;
use App\Services\FcmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class NotificationController extends BaseAgentApiController
{
    public function __construct(
        protected AgentNotificationService $notificationService,
        protected FcmService $fcmService
    ) {}

    /**
     * Return list of agent notifications with unread count and pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $category = (string) ($request->get('category') ?? $request->get('type', 'all'));

        $serviceData = $this->notificationService->getNotifications(
            agent: $agent,
            category: $category,
            limit: 0,
            forMobileApi: true
        );

        $items = collect($serviceData['notifications'])->map(static function (array $item): array {
            return [
                'id' => (int) $item['id'],
                'title' => (string) $item['title'],
                'body' => (string) ($item['body'] ?? ''),
                'category' => (string) $item['category'],
                'is_read' => (bool) $item['is_read'],
                'created_at' => (string) $item['created_at'],
                'link_route' => $item['link_route'] ?? null,
                'entity_type' => $item['entity_type'] ?? null,
                'entity_id' => $item['entity_id'] ?? null,
                'meta' => $item['meta'] ?? null,
            ];
        })->values();

        $page = max(1, (int) $request->get('page', 1));
        $perPage = max(1, min(50, (int) $request->get('per_page', 20)));
        $slice = $items->slice(($page - 1) * $perPage, $perPage)->values();

        $paginator = new LengthAwarePaginator(
            $slice,
            $items->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return response()->json([
            'unread_count' => (int) $serviceData['unread_count'],
            'counts' => $serviceData['counts'],
            'data' => $slice->all(),
            'meta' => $this->formatPaginationMeta($paginator),
        ]);
    }

    /**
     * Mark a single notification as read.
     */
    public function markAsRead(Request $request, int|string $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->notificationService->markAsRead($agent, (int) $id);

        return response()->json([
            'success' => true,
            'message' => 'Notification marked as read.',
            'unread_count' => $this->notificationService->getUnreadCount($agent),
        ]);
    }

    /**
     * Mark all notifications as read for this agent.
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->notificationService->markAllAsRead($agent);

        return response()->json([
            'success' => true,
            'message' => 'All notifications marked as read.',
            'unread_count' => 0,
        ]);
    }

    /**
     * Register or refresh an FCM device token for push notifications.
     */
    public function registerDeviceToken(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent(requireActive: false);

        $validated = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
            'platform' => ['nullable', 'string', 'in:android,ios,web'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $this->upsertAgentDeviceToken(
            agent: $agent,
            userId: auth()->id(),
            token: trim($validated['token']),
            platform: $validated['platform'] ?? 'android',
            deviceName: $validated['device_name'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Device token registered successfully.',
        ]);
    }

    /**
     * Unregister an FCM device token on logout or permission revocation.
     */
    public function unregisterDeviceToken(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent(requireActive: false);

        $validated = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
        ]);

        $tokenHash = hash('sha256', trim($validated['token']));

        AgentDeviceToken::where('agent_id', $agent->id)
            ->where('token_hash', $tokenHash)
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Device token removed successfully.',
        ]);
    }

    /**
     * Create a test notification and send a diagnostic FCM push to the authenticated agent's devices.
     */
    public function sendTestPush(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $title = 'Pristine Agro Test Notification';
        $body = "Push notification verified for {$agent->name} ({$agent->agent_id}).";

        $notification = $this->notificationService->notify(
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

        $fcmResult = $this->fcmService->sendDiagnosticPush(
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

        if ($notification && $fcmResult['sent_count'] > 0) {
            $notification->updateQuietly(['pushed_at' => now()]);
        }

        return response()->json([
            'success' => true,
            'message' => $fcmResult['sent_count'] > 0
                ? "Test push sent to {$fcmResult['sent_count']} device(s)."
                : 'In-app notification created. '.($fcmResult['errors'][0] ?? 'No active FCM device pushed.'),
            'notification_id' => $notification ? (int) $notification->id : null,
            'fcm' => $fcmResult,
        ]);
    }

    protected function upsertAgentDeviceToken(
        Agent $agent,
        ?int $userId,
        string $token,
        string $platform = 'android',
        ?string $deviceName = null
    ): void {
        $tokenHash = hash('sha256', $token);

        AgentDeviceToken::updateOrCreate(
            ['token_hash' => $tokenHash],
            [
                'agent_id' => $agent->id,
                'user_id' => $userId,
                'token' => $token,
                'platform' => $platform,
                'device_name' => $deviceName,
                'is_active' => true,
                'last_used_at' => now(),
            ]
        );
    }
}
