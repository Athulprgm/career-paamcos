<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Commission;
use App\Models\Deposit;
use App\Models\PromotionRequest;
use App\Services\AgentNotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        protected AgentNotificationService $notificationService
    ) {}

    /**
     * Render full Agent notifications page.
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $agent = $user?->agentProfile;

        if (! $agent) {
            abort(403, 'No agent profile linked.');
        }

        $agentId = (int) $agent->id;
        $branchId = (int) ($agent->branch_id ?? $user->branch_id);
        $today = Carbon::today()->toDateString();
        $thirtyDaysFromNow = Carbon::today()->addDays(30)->toDateString();

        $typeFilter = (string) $request->get('type', 'all');

        // 1. Deposit Status Updates (Recent approved, activated, matured, rejected)
        $depositUpdates = Deposit::where('agent_id', $agentId)
            ->where(function ($q) use ($today, $thirtyDaysFromNow) {
                $q->whereIn('status', [Deposit::STATUS_APPROVED, Deposit::STATUS_ACTIVE, Deposit::STATUS_REJECTED, Deposit::STATUS_MATURED])
                    ->orWhere(function ($sub) use ($today, $thirtyDaysFromNow) {
                        $sub->where('status', Deposit::STATUS_ACTIVE)
                            ->whereBetween('maturity_date', [$today, $thirtyDaysFromNow]);
                    });
            })
            ->with(['customer', 'scheme'])
            ->latest('updated_at')
            ->limit(20)
            ->get();

        // 2. Commission Updates (Approved, Payable, Paid)
        $commissionUpdates = Commission::where('agent_id', $agentId)
            ->whereIn('status', [Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE, Commission::STATUS_PAID, Commission::STATUS_PENDING])
            ->with(['deposit', 'customer'])
            ->latest('updated_at')
            ->limit(20)
            ->get();

        // 3. Promotion / Career Updates
        $careerUpdates = PromotionRequest::where('agent_id', $agentId)
            ->with(['currentLevel', 'proposedLevel', 'reviewer'])
            ->latest()
            ->limit(10)
            ->get();

        // 4. Branch Admin Announcements / Notices
        $branchNotices = AuditLog::where('branch_id', $branchId)
            ->whereIn('event', [
                'deposit_approved',
                'deposit_rejected',
                'deposit_closed',
                'promotion_approved',
                'promotion_rejected',
            ])
            ->latest()
            ->limit(15)
            ->get();

        $serviceData = $this->notificationService->getNotifications($agent, $typeFilter, 50);
        $aggregatedNotifications = $serviceData['notifications'];
        $unreadCount = $serviceData['unread_count'];
        $counts = $serviceData['counts'];

        return view('agent.notifications.index', compact(
            'depositUpdates',
            'commissionUpdates',
            'careerUpdates',
            'branchNotices',
            'counts',
            'typeFilter',
            'aggregatedNotifications',
            'unreadCount'
        ));
    }

    /**
     * Quick feed endpoint for dynamic notification popup.
     */
    public function feed(Request $request): JsonResponse
    {
        $user = auth()->user();
        $agent = $user?->agentProfile;

        if (! $agent) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: No agent profile linked.',
            ], 403);
        }

        $category = (string) $request->get('category', 'all');
        $limit = min((int) $request->get('limit', 20), 50);

        $data = $this->notificationService->getNotifications($agent, $category, $limit);

        return response()->json([
            'success' => true,
            'unread_count' => $data['unread_count'],
            'counts' => $data['counts'],
            'notifications' => $data['notifications'],
        ]);
    }

    /**
     * Mark a single notification as read.
     */
    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $user = auth()->user();
        $agent = $user?->agentProfile;

        if (! $agent) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: No agent profile linked.',
            ], 403);
        }

        $this->notificationService->markAsRead($agent, $id);
        $newUnread = $this->notificationService->getUnreadCount($agent);

        return response()->json([
            'success' => true,
            'message' => 'Notification marked as read.',
            'unread_count' => $newUnread,
        ]);
    }

    /**
     * Mark all notifications as read for current agent.
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $user = auth()->user();
        $agent = $user?->agentProfile;

        if (! $agent) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: No agent profile linked.',
            ], 403);
        }

        $this->notificationService->markAllAsRead($agent);

        return response()->json([
            'success' => true,
            'message' => 'All notifications marked as read.',
            'unread_count' => 0,
        ]);
    }
}
