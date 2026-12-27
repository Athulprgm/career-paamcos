<?php

namespace App\Http\Controllers\Api\Agent;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Services\SupportTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportTicketController extends BaseAgentApiController
{
    public function __construct(
        protected SupportTicketService $supportTicketService
    ) {}

    /**
     * GET /api/v1/agent/support-tickets
     */
    public function index(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent(false);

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

        $tickets = $query->get();

        $baseQuery = SupportTicket::query()->forAgent((int) $agent->id);
        $summary = [
            'total' => (clone $baseQuery)->count(),
            'open' => (clone $baseQuery)->where('status', SupportTicket::STATUS_OPEN)->count(),
            'in_progress' => (clone $baseQuery)->where('status', SupportTicket::STATUS_IN_PROGRESS)->count(),
            'resolved' => (clone $baseQuery)->where('status', SupportTicket::STATUS_RESOLVED)->count(),
            'closed' => (clone $baseQuery)->where('status', SupportTicket::STATUS_CLOSED)->count(),
            'unread_replies' => (int) (clone $baseQuery)->sum('agent_unread_count'),
        ];

        return response()->json([
            'data' => $tickets->map(fn (SupportTicket $ticket): array => $this->formatTicket($ticket, false))->values()->all(),
            'summary' => $summary,
            'meta' => [
                'categories' => SupportTicket::CATEGORIES,
                'priorities' => SupportTicket::PRIORITIES,
                'statuses' => SupportTicket::STATUSES,
            ],
        ]);
    }

    /**
     * POST /api/v1/agent/support-tickets
     */
    public function store(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent(false);

        $validated = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'category' => ['nullable', 'string', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['nullable', 'string', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'message' => ['required', 'string', 'min:5', 'max:3000'],
        ]);

        $validated['category'] = $validated['category'] ?? 'general';
        $validated['priority'] = $validated['priority'] ?? SupportTicket::PRIORITY_NORMAL;

        $ticket = $this->supportTicketService->createTicket($agent, $request->user(), $validated);
        $ticket->loadCount('messages');

        return response()->json([
            'message' => 'Support ticket submitted successfully. Our Super Admin team will respond soon.',
            'data' => $this->formatTicket($ticket, true),
        ], 201);
    }

    /**
     * GET /api/v1/agent/support-tickets/{id}
     */
    public function show(int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent(false);

        $ticket = SupportTicket::query()
            ->forAgent((int) $agent->id)
            ->with(['messages', 'latestMessage'])
            ->withCount('messages')
            ->find($id);

        if (! $ticket) {
            return response()->json(['message' => 'Support ticket not found.'], 404);
        }

        $ticket->markReadByAgent();
        $ticket->refresh()->load(['messages', 'latestMessage'])->loadCount('messages');

        return response()->json([
            'data' => $this->formatTicket($ticket, true),
        ]);
    }

    /**
     * POST /api/v1/agent/support-tickets/{id}/reply
     */
    public function reply(Request $request, int $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent(false);

        $ticket = SupportTicket::query()
            ->forAgent((int) $agent->id)
            ->find($id);

        if (! $ticket) {
            return response()->json(['message' => 'Support ticket not found.'], 404);
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:3000'],
        ]);

        $this->supportTicketService->replyAsAgent($ticket, $agent, $request->user(), $validated['message']);
        $ticket->refresh()->load(['messages', 'latestMessage'])->loadCount('messages');

        return response()->json([
            'message' => 'Reply sent successfully.',
            'data' => $this->formatTicket($ticket, true),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatTicket(SupportTicket $ticket, bool $includeMessages): array
    {
        $payload = [
            'id' => (int) $ticket->id,
            'ticket_number' => (string) $ticket->ticket_number,
            'subject' => (string) $ticket->subject,
            'category' => (string) $ticket->category,
            'category_label' => $ticket->categoryLabel(),
            'priority' => (string) $ticket->priority,
            'priority_label' => $ticket->priorityLabel(),
            'status' => (string) $ticket->status,
            'status_label' => $ticket->statusLabel(),
            'last_reply_at' => $ticket->last_reply_at?->toISOString(),
            'last_reply_by_type' => $ticket->last_reply_by_type,
            'last_message_preview' => $ticket->latestMessage?->message,
            'messages_count' => (int) ($ticket->messages_count ?? ($ticket->relationLoaded('messages') ? $ticket->messages->count() : 0)),
            'unread_count' => (int) $ticket->agent_unread_count,
            'resolved_at' => $ticket->resolved_at?->toISOString(),
            'closed_at' => $ticket->closed_at?->toISOString(),
            'created_at' => $ticket->created_at?->toISOString(),
            'updated_at' => $ticket->updated_at?->toISOString(),
        ];

        if ($includeMessages) {
            $payload['messages'] = $ticket->messages->map(fn (SupportTicketMessage $msg): array => [
                'id' => (int) $msg->id,
                'sender_type' => (string) $msg->sender_type,
                'sender_name' => (string) $msg->sender_name,
                'message' => (string) $msg->message,
                'is_from_admin' => $msg->isFromSuperAdmin(),
                'read_at' => $msg->read_at?->toISOString(),
                'created_at' => $msg->created_at?->toISOString(),
            ])->values()->all();
        }

        return $payload;
    }
}
