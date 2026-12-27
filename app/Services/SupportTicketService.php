<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SupportTicketService
{
    public function __construct(
        protected AgentNotificationService $notificationService
    ) {}

    /**
     * Create a new Help & Support ticket with its opening agent message.
     *
     * @param  array{subject: string, category?: string|null, priority?: string|null, message: string}  $data
     */
    public function createTicket(Agent $agent, User $user, array $data): SupportTicket
    {
        return DB::transaction(function () use ($agent, $user, $data): SupportTicket {
            $now = now();

            $ticket = SupportTicket::create([
                'agent_id' => $agent->id,
                'user_id' => $user->id,
                'subject' => trim($data['subject']),
                'category' => ! empty($data['category']) ? $data['category'] : 'general',
                'priority' => ! empty($data['priority']) ? $data['priority'] : SupportTicket::PRIORITY_NORMAL,
                'status' => SupportTicket::STATUS_OPEN,
                'last_reply_at' => $now,
                'last_reply_by_type' => SupportTicket::SENDER_AGENT,
                'agent_unread_count' => 0,
                'admin_unread_count' => 1,
            ]);

            $ticket->messages()->create([
                'sender_user_id' => $user->id,
                'sender_type' => SupportTicket::SENDER_AGENT,
                'sender_name' => (string) ($agent->name ?: $user->name),
                'message' => trim($data['message']),
            ]);

            return $ticket->load(['messages', 'latestMessage', 'agent.branch', 'agent.rank']);
        });
    }

    /**
     * Append a reply from the owning agent. Reopens resolved/closed tickets automatically.
     */
    public function replyAsAgent(SupportTicket $ticket, Agent $agent, User $user, string $message): SupportTicketMessage
    {
        return DB::transaction(function () use ($ticket, $agent, $user, $message): SupportTicketMessage {
            $reply = $ticket->messages()->create([
                'sender_user_id' => $user->id,
                'sender_type' => SupportTicket::SENDER_AGENT,
                'sender_name' => (string) ($agent->name ?: $user->name),
                'message' => trim($message),
            ]);

            $updates = [
                'last_reply_at' => now(),
                'last_reply_by_type' => SupportTicket::SENDER_AGENT,
                'admin_unread_count' => $ticket->admin_unread_count + 1,
                'agent_unread_count' => 0,
            ];

            if (in_array($ticket->status, [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED], true)) {
                $updates['status'] = SupportTicket::STATUS_OPEN;
                $updates['resolved_at'] = null;
                $updates['closed_at'] = null;
            }

            $ticket->update($updates);

            return $reply;
        });
    }

    /**
     * Append a reply from a Super Admin and notify the agent.
     */
    public function replyAsSuperAdmin(
        SupportTicket $ticket,
        User $admin,
        string $message,
        ?string $newStatus = null
    ): SupportTicketMessage {
        $reply = DB::transaction(function () use ($ticket, $admin, $message, $newStatus): SupportTicketMessage {
            $ticket->markReadByAdmin();

            $reply = $ticket->messages()->create([
                'sender_user_id' => $admin->id,
                'sender_type' => SupportTicket::SENDER_SUPERADMIN,
                'sender_name' => (string) ($admin->name ?: 'Super Admin'),
                'message' => trim($message),
            ]);

            $targetStatus = $newStatus;
            if ($targetStatus === null || $targetStatus === '') {
                $targetStatus = $ticket->status === SupportTicket::STATUS_OPEN
                    ? SupportTicket::STATUS_IN_PROGRESS
                    : $ticket->status;
            }

            $updates = [
                'status' => $targetStatus,
                'last_reply_at' => now(),
                'last_reply_by_type' => SupportTicket::SENDER_SUPERADMIN,
                'agent_unread_count' => $ticket->agent_unread_count + 1,
                'admin_unread_count' => 0,
            ];

            if ($targetStatus === SupportTicket::STATUS_RESOLVED) {
                $updates['resolved_at'] = now();
                $updates['resolved_by'] = $admin->id;
            } elseif ($targetStatus === SupportTicket::STATUS_CLOSED) {
                $updates['closed_at'] = now();
                $updates['resolved_by'] = $admin->id;
                if ($ticket->resolved_at === null) {
                    $updates['resolved_at'] = now();
                }
            } elseif (in_array($targetStatus, [SupportTicket::STATUS_OPEN, SupportTicket::STATUS_IN_PROGRESS], true)) {
                $updates['resolved_at'] = null;
                $updates['closed_at'] = null;
            }

            $ticket->update($updates);

            return $reply;
        });

        $this->notifyAgentOfReply($ticket->fresh(['agent']), $admin, $message);

        return $reply;
    }

    /**
     * Update ticket status from Super Admin portal.
     */
    public function updateStatus(SupportTicket $ticket, User $admin, string $status): SupportTicket
    {
        $updates = [
            'status' => $status,
            'admin_unread_count' => 0,
        ];

        if ($status === SupportTicket::STATUS_RESOLVED) {
            $updates['resolved_at'] = now();
            $updates['resolved_by'] = $admin->id;
            $updates['closed_at'] = null;
        } elseif ($status === SupportTicket::STATUS_CLOSED) {
            $updates['closed_at'] = now();
            $updates['resolved_by'] = $admin->id;
            if ($ticket->resolved_at === null) {
                $updates['resolved_at'] = now();
            }
        } else {
            $updates['resolved_at'] = null;
            $updates['closed_at'] = null;
        }

        $ticket->update($updates);

        if (in_array($status, [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED], true)) {
            $this->notifyAgentOfStatusChange($ticket->fresh(['agent']), $admin, $status);
        }

        return $ticket->fresh(['agent', 'resolver']);
    }

    protected function notifyAgentOfReply(SupportTicket $ticket, User $admin, string $message): void
    {
        if (! $ticket->agent) {
            return;
        }

        try {
            $this->notificationService->notify(
                agent: $ticket->agent,
                category: 'notices',
                type: 'support_ticket_replied',
                title: "Support Reply: {$ticket->ticket_number}",
                body: Str::limit(trim($message), 140),
                entityType: 'support_ticket',
                entityId: (int) $ticket->id,
                linkRoute: "/support/{$ticket->id}",
                webLink: route('agent.support.show', $ticket),
                meta: $ticket->subject,
                data: [
                    'ticket_id' => (int) $ticket->id,
                    'ticket_number' => $ticket->ticket_number,
                    'status' => $ticket->status,
                ],
                performedBy: $admin
            );
        } catch (Throwable $e) {
            Log::warning('Support ticket reply notification error: '.$e->getMessage());
        }
    }

    protected function notifyAgentOfStatusChange(SupportTicket $ticket, User $admin, string $status): void
    {
        if (! $ticket->agent) {
            return;
        }

        try {
            $label = SupportTicket::STATUSES[$status] ?? ucfirst($status);
            $this->notificationService->notify(
                agent: $ticket->agent,
                category: 'notices',
                type: 'support_ticket_status_updated',
                title: "Support Ticket {$label}: {$ticket->ticket_number}",
                body: "Your support ticket \"{$ticket->subject}\" has been marked as {$label}.",
                entityType: 'support_ticket',
                entityId: (int) $ticket->id,
                linkRoute: "/support/{$ticket->id}",
                webLink: route('agent.support.show', $ticket),
                meta: $ticket->subject,
                data: [
                    'ticket_id' => (int) $ticket->id,
                    'ticket_number' => $ticket->ticket_number,
                    'status' => $status,
                ],
                performedBy: $admin
            );
        } catch (Throwable $e) {
            Log::warning('Support ticket status notification error: '.$e->getMessage());
        }
    }
}
