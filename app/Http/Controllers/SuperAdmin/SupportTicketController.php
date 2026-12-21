<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function __construct(
        protected SupportTicketService $supportTicketService
    ) {}

    public function index(Request $request): View
    {
        $status = (string) $request->input('status', 'all');
        $priority = (string) $request->input('priority', 'all');
        $search = trim((string) $request->input('search', ''));

        $query = SupportTicket::query()
            ->with(['agent.branch', 'agent.rank', 'latestMessage'])
            ->withCount('messages')
            ->orderByDesc('admin_unread_count')
            ->orderByDesc('last_reply_at')
            ->orderByDesc('id');

        if ($status !== '' && $status !== 'all' && array_key_exists($status, SupportTicket::STATUSES)) {
            $query->where('status', $status);
        } elseif ($status === 'active') {
            $query->needsAttention();
        }

        if ($priority !== '' && $priority !== 'all' && array_key_exists($priority, SupportTicket::PRIORITIES)) {
            $query->where('priority', $priority);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhereHas('agent', function ($agentQuery) use ($search): void {
                        $agentQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('agent_id', 'like', "%{$search}%")
                            ->orWhere('member_code', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        $tickets = $query->paginate(15)->withQueryString();

        $counts = [
            'total' => SupportTicket::count(),
            'open' => SupportTicket::where('status', SupportTicket::STATUS_OPEN)->count(),
            'in_progress' => SupportTicket::where('status', SupportTicket::STATUS_IN_PROGRESS)->count(),
            'resolved' => SupportTicket::where('status', SupportTicket::STATUS_RESOLVED)->count(),
            'closed' => SupportTicket::where('status', SupportTicket::STATUS_CLOSED)->count(),
            'unread' => (int) SupportTicket::sum('admin_unread_count'),
            'urgent_open' => SupportTicket::needsAttention()->where('priority', SupportTicket::PRIORITY_URGENT)->count(),
        ];

        return view('superadmin.support.index', [
            'tickets' => $tickets,
            'counts' => $counts,
            'status' => $status,
            'priority' => $priority,
            'search' => $search,
            'priorities' => SupportTicket::PRIORITIES,
        ]);
    }

    public function show(SupportTicket $supportTicket): View
    {
        $supportTicket->markReadByAdmin();
        $supportTicket->refresh()->load(['agent.branch', 'agent.rank', 'resolver', 'messages']);

        return view('superadmin.support.show', [
            'ticket' => $supportTicket,
            'statuses' => SupportTicket::STATUSES,
        ]);
    }

    public function reply(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        if (! Auth::user()?->isSuperAdmin()) {
            abort(403, 'Unauthorized: Only Super Administrators can reply to agent support tickets.');
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:3000'],
            'status' => ['nullable', 'string', Rule::in(array_keys(SupportTicket::STATUSES))],
        ]);

        $this->supportTicketService->replyAsSuperAdmin(
            $supportTicket,
            Auth::user(),
            $validated['message'],
            $validated['status'] ?? null
        );

        return redirect()
            ->route('superadmin.support.show', $supportTicket)
            ->with('success', "Reply sent to {$supportTicket->agent?->name} for ticket {$supportTicket->ticket_number}.");
    }

    public function updateStatus(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        if (! Auth::user()?->isSuperAdmin()) {
            abort(403, 'Unauthorized: Only Super Administrators can update ticket status.');
        }

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(SupportTicket::STATUSES))],
        ]);

        $this->supportTicketService->updateStatus($supportTicket, Auth::user(), $validated['status']);

        $label = SupportTicket::STATUSES[$validated['status']] ?? ucfirst($validated['status']);

        return redirect()
            ->route('superadmin.support.show', $supportTicket)
            ->with('success', "Ticket {$supportTicket->ticket_number} marked as {$label}.");
    }
}
