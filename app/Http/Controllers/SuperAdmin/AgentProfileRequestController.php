<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AgentProfileChangeRequest;
use App\Services\AgentNotificationService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class AgentProfileRequestController extends Controller
{
    /**
     * Display a listing of agent profile change requests.
     */
    public function index(Request $request): View
    {
        $status = $request->input('status', 'all');
        $search = $request->input('search');

        $query = AgentProfileChangeRequest::with(['agent.rank', 'agent.branch', 'user', 'reviewer'])
            ->latest();

        if ($status === 'pending') {
            $query->where('status', AgentProfileChangeRequest::STATUS_PENDING);
        } elseif ($status === 'approved') {
            $query->where('status', AgentProfileChangeRequest::STATUS_APPROVED);
        } elseif ($status === 'rejected') {
            $query->where('status', AgentProfileChangeRequest::STATUS_REJECTED);
        } elseif ($status === 'urgent') {
            $query->where('is_urgent', true);
        }

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('request_number', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhereHas('agent', function ($agentQuery) use ($search) {
                        $agentQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('agent_id', 'like', "%{$search}%")
                            ->orWhere('member_code', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        $requests = $query->paginate(15)->withQueryString();

        $counts = [
            'total' => AgentProfileChangeRequest::count(),
            'pending' => AgentProfileChangeRequest::where('status', AgentProfileChangeRequest::STATUS_PENDING)->count(),
            'urgent' => AgentProfileChangeRequest::where('is_urgent', true)->where('status', AgentProfileChangeRequest::STATUS_PENDING)->count(),
            'approved' => AgentProfileChangeRequest::where('status', AgentProfileChangeRequest::STATUS_APPROVED)->count(),
            'rejected' => AgentProfileChangeRequest::where('status', AgentProfileChangeRequest::STATUS_REJECTED)->count(),
        ];

        return view('superadmin.agent-requests.index', compact('requests', 'counts', 'status', 'search'));
    }

    /**
     * Display the specified change request for review.
     */
    public function show(AgentProfileChangeRequest $agentProfileChangeRequest): View
    {
        $agentProfileChangeRequest->loadMissing(['agent.rank', 'agent.branch', 'user', 'reviewer']);

        return view('superadmin.agent-requests.show', [
            'changeRequest' => $agentProfileChangeRequest,
            'agent' => $agentProfileChangeRequest->agent,
        ]);
    }

    /**
     * Approve and apply the requested profile changes.
     */
    public function approve(Request $request, AgentProfileChangeRequest $agentProfileChangeRequest): RedirectResponse
    {
        if (! Auth::user()->isSuperAdmin()) {
            abort(403, 'Unauthorized: Only Super Administrators can approve agent profile changes.');
        }

        if ($agentProfileChangeRequest->isApproved()) {
            return back()->with('error', 'This request has already been approved.');
        }

        if ($agentProfileChangeRequest->isRejected()) {
            return back()->with('error', 'Rejected requests cannot be approved. Ask the agent to submit a new request.');
        }

        $validated = $request->validate([
            'admin_remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $agentProfileChangeRequest->applyChanges(Auth::user(), $validated['admin_remarks'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        try {
            app(AgentNotificationService::class)->notifyProfileRequestEvent($agentProfileChangeRequest->fresh(), 'approved');
        } catch (\Throwable $e) {
            Log::warning("Profile request approve notification error: {$e->getMessage()}");
        }

        return redirect()->route('superadmin.agent-requests.show', $agentProfileChangeRequest)
            ->with('success', "Change Request #{$agentProfileChangeRequest->request_number} has been approved and profile changes applied successfully.");
    }

    /**
     * Reject the requested profile changes.
     */
    public function reject(Request $request, AgentProfileChangeRequest $agentProfileChangeRequest): RedirectResponse
    {
        if (! Auth::user()->isSuperAdmin()) {
            abort(403, 'Unauthorized: Only Super Administrators can reject agent profile changes.');
        }

        if ($agentProfileChangeRequest->isRejected()) {
            return back()->with('error', 'This request has already been rejected.');
        }

        if ($agentProfileChangeRequest->isApproved()) {
            return back()->with('error', 'Approved requests cannot be rejected because changes have already been applied.');
        }

        $validated = $request->validate([
            'admin_remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $agentProfileChangeRequest->reject(Auth::user(), $validated['admin_remarks'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        try {
            app(AgentNotificationService::class)->notifyProfileRequestEvent($agentProfileChangeRequest->fresh(), 'rejected');
        } catch (\Throwable $e) {
            Log::warning("Profile request reject notification error: {$e->getMessage()}");
        }

        return redirect()->route('superadmin.agent-requests.show', $agentProfileChangeRequest)
            ->with('success', "Change Request #{$agentProfileChangeRequest->request_number} has been rejected.");
    }
}
