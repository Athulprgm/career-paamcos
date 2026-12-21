<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\SupportTicket;
use App\Services\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function __construct(
        protected SupportTicketService $supportTicketService
    ) {}

    public function index(Request $request): View
    {
        $agent = $this->resolveAgent();
        $status = (string) $request->input('status', 'all');
        $search = trim((string) $request->input('search', ''));

        $query = SupportTicket::query()
            ->forAgent((int) $agent->id)
            ->with(['latestMessage'])
            ->withCount('messages')
            ->orderByDesc('last_reply_at')
            ->orderByDesc('id');

        if ($status !== '' && $status !== 'all' && array_key_exists($status, SupportTicket::STATUSES)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        $tickets = $query->paginate(12)->withQueryString();

        $baseQuery = SupportTicket::query()->forAgent((int) $agent->id);
        $counts = [
            'total' => (clone $baseQuery)->count(),
            'open' => (clone $baseQuery)->where('status', SupportTicket::STATUS_OPEN)->count(),
            'in_progress' => (clone $baseQuery)->where('status', SupportTicket::STATUS_IN_PROGRESS)->count(),
            'resolved' => (clone $baseQuery)->where('status', SupportTicket::STATUS_RESOLVED)->count(),
            'closed' => (clone $baseQuery)->where('status', SupportTicket::STATUS_CLOSED)->count(),
            'unread' => (int) (clone $baseQuery)->sum('agent_unread_count'),
        ];

        return view('agent.support.index', [
            'tickets' => $tickets,
            'counts' => $counts,
            'status' => $status,
            'search' => $search,
            'categories' => SupportTicket::CATEGORIES,
            'priorities' => SupportTicket::PRIORITIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $agent = $this->resolveAgent();

        $validated = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'category' => ['required', 'string', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['required', 'string', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'message' => ['required', 'string', 'min:5', 'max:3000'],
        ]);

        $ticket = $this->supportTicketService->createTicket($agent, $request->user(), $validated);

        return redirect()
            ->route('agent.support.show', $ticket)
            ->with('success', "Support ticket {$ticket->ticket_number} submitted. Super Admin will review and reply shortly.");
    }

    public function show(SupportTicket $supportTicket): View
    {
        $agent = $this->resolveAgent();

        if ((int) $supportTicket->agent_id !== (int) $agent->id) {
            abort(403, 'You do not have access to this support ticket.');
        }

        $supportTicket->markReadByAgent();
        $supportTicket->refresh()->load(['messages', 'agent.branch', 'agent.rank']);

        return view('agent.support.show', [
            'ticket' => $supportTicket,
        ]);
    }

    public function reply(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        $agent = $this->resolveAgent();

        if ((int) $supportTicket->agent_id !== (int) $agent->id) {
            abort(403, 'You do not have access to this support ticket.');
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:3000'],
        ]);

        $this->supportTicketService->replyAsAgent($supportTicket, $agent, $request->user(), $validated['message']);

        return redirect()
            ->route('agent.support.show', $supportTicket)
            ->with('success', 'Your reply has been sent to Support.');
    }

    protected function resolveAgent(): Agent
    {
        $agent = auth()->user()?->agentProfile;
        if (! $agent) {
            abort(403, 'No agent profile linked to this account.');
        }

        return $agent;
    }
}
