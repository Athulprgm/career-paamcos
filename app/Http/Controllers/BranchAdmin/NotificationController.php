<?php

namespace App\Http\Controllers\BranchAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Commission;
use App\Models\Deposit;
use App\Models\PromotionRequest;
use App\Models\ShareTransaction;
use Carbon\Carbon;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Display operational notifications for the assigned branch.
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $branchId = (int) $user->branch_id;
        $today = Carbon::today()->toDateString();
        $thirtyDaysFromNow = Carbon::today()->addDays(30)->toDateString();

        $typeFilter = $request->get('type', 'all');

        // 1. Upcoming Deposit Maturities
        $maturingDeposits = Deposit::where('branch_id', $branchId)
            ->where('status', Deposit::STATUS_ACTIVE)
            ->whereBetween('maturity_date', [$today, $thirtyDaysFromNow])
            ->with(['customer', 'scheme', 'agent'])
            ->orderBy('maturity_date')
            ->limit(20)
            ->get();

        // 2. Commission Updates (Pending approval or payable)
        $pendingCommissions = Commission::where('branch_id', $branchId)
            ->whereIn('status', [Commission::STATUS_PENDING, Commission::STATUS_PAYABLE])
            ->with(['agent', 'deposit'])
            ->latest()
            ->limit(20)
            ->get();

        // 3. Promotion Requests (Pending review)
        $promotionRequests = PromotionRequest::where('branch_id', $branchId)
            ->where('status', PromotionRequest::STATUS_PENDING_REVIEW)
            ->with(['agent', 'currentLevel', 'proposedLevel', 'requester'])
            ->latest()
            ->limit(20)
            ->get();

        // 4. Important Admin Notices (Recent high-priority operational audit logs, excluding own actions)
        $adminNotices = AuditLog::where('branch_id', $branchId)
            ->whereIn('event', [
                'deposit_approved',
                'deposit_rejected',
                'deposit_closed',
                'kyc_approved',
                'kyc_rejected',
                'promotion_approved',
                'promotion_rejected',
                'share_purchase_recorded',
                'share_payment_verified',
                'share_purchase_approved',
                'share_purchase_rejected',
            ])
            ->where(function ($q) use ($user): void {
                $q->whereNull('user_id')
                    ->orWhere('user_id', '!=', (int) $user->id);
            })
            ->latest()
            ->limit(15)
            ->get();

        // 5. Pending Share Purchases
        $pendingSharePurchases = ShareTransaction::where('branch_id', $branchId)
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
            ->with(['shareAccount', 'agent', 'customer'])
            ->latest()
            ->limit(15)
            ->get();

        // Total count of actionable items
        $totalActionableCount = $maturingDeposits->count()
            + $pendingCommissions->count()
            + $promotionRequests->count()
            + $pendingSharePurchases->count();

        $counts = [
            'total' => $totalActionableCount,
            'maturities' => $maturingDeposits->count(),
            'commissions' => $pendingCommissions->count(),
            'promotions' => $promotionRequests->count(),
            'shares' => $pendingSharePurchases->count(),
            'notices' => $adminNotices->count(),
        ];

        return view('branch-admin.notifications.index', compact(
            'maturingDeposits',
            'pendingCommissions',
            'promotionRequests',
            'pendingSharePurchases',
            'adminNotices',
            'counts',
            'typeFilter'
        ));
    }
}
