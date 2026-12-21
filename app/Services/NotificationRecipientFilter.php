<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentDeviceToken;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Centralized notification recipient filter enforcing the global rule:
 *   recipient_user_id != performed_by_user_id
 *
 * Also deduplicates recipients (by agent ID and user ID) and FCM device tokens
 * so users with multiple roles or duplicate device records never receive
 * self-notifications or duplicate deliveries.
 */
class NotificationRecipientFilter
{
    /**
     * Notification types intentionally allowed to target the acting user
     * (scheduled reminders, security alerts, system notifications, diagnostics).
     *
     * @var array<int, string>
     */
    public const SELF_NOTIFICATION_ALLOWED_TYPES = [
        'lead_follow_up_reminder',
        'scheduled_reminder',
        'security_alert',
        'password_changed',
        'login_alert',
        'system_alert',
        'test_push',
    ];

    /**
     * Resolve the user ID who performed the action.
     * Captures explicit actor if supplied (important for queued/deferred jobs and services),
     * falling back to the currently authenticated user across web/sanctum guards.
     */
    public function resolveActorUserId(User|int|null $performedBy = null): ?int
    {
        if ($performedBy instanceof User) {
            return $performedBy->id !== null ? (int) $performedBy->id : null;
        }

        if (is_int($performedBy)) {
            return $performedBy > 0 ? $performedBy : null;
        }

        $id = auth()->id();
        if ($id !== null) {
            return (int) $id;
        }

        $sanctumId = auth('sanctum')->id();

        return $sanctumId !== null ? (int) $sanctumId : null;
    }

    /**
     * Determine whether a notification type is an intentional exception to self-exclusion.
     */
    public function isExceptionType(string $type): bool
    {
        return $type !== '' && in_array($type, self::SELF_NOTIFICATION_ALLOWED_TYPES, true);
    }

    /**
     * Resolve the owning User ID for an Agent recipient.
     */
    public function resolveAgentUserId(Agent $agent): ?int
    {
        return $agent->user_id !== null ? (int) $agent->user_id : null;
    }

    /**
     * Determine whether an Agent should receive a notification for an action.
     */
    public function shouldNotifyAgent(
        Agent $agent,
        User|int|null $performedBy = null,
        string $type = '',
        bool $allowSelf = false
    ): bool {
        if ($allowSelf || $this->isExceptionType($type)) {
            return true;
        }

        $actorUserId = $this->resolveActorUserId($performedBy);
        if ($actorUserId === null) {
            return true;
        }

        $recipientUserId = $this->resolveAgentUserId($agent);
        if ($recipientUserId !== null && $recipientUserId === $actorUserId) {
            return false;
        }

        return true;
    }

    /**
     * Determine whether a User should receive a notification for an action.
     */
    public function shouldNotifyUser(
        User|int $recipient,
        User|int|null $performedBy = null,
        string $type = '',
        bool $allowSelf = false
    ): bool {
        if ($allowSelf || $this->isExceptionType($type)) {
            return true;
        }

        $actorUserId = $this->resolveActorUserId($performedBy);
        if ($actorUserId === null) {
            return true;
        }

        $recipientUserId = $recipient instanceof User ? (int) $recipient->id : (int) $recipient;

        return $recipientUserId !== $actorUserId;
    }

    /**
     * Filter and deduplicate a list of Agent recipients.
     *
     * Excludes the action-performing user and deduplicates by both agent ID and user ID.
     *
     * @param  iterable<int|string, Agent|null>  $agents
     * @return Collection<int, Agent>
     */
    public function filterAgents(
        iterable $agents,
        User|int|null $performedBy = null,
        string $type = '',
        bool $allowSelf = false
    ): Collection {
        $actorUserId = $this->resolveActorUserId($performedBy);
        $seenAgentIds = [];
        $seenUserIds = [];
        $eligible = collect();

        foreach ($agents as $agent) {
            if (! $agent instanceof Agent) {
                continue;
            }

            if (! $this->shouldNotifyAgent($agent, $actorUserId, $type, $allowSelf)) {
                continue;
            }

            $agentId = (int) $agent->id;
            if (isset($seenAgentIds[$agentId])) {
                continue;
            }

            $userId = $this->resolveAgentUserId($agent);
            if ($userId !== null && isset($seenUserIds[$userId])) {
                continue;
            }

            $seenAgentIds[$agentId] = true;
            if ($userId !== null) {
                $seenUserIds[$userId] = true;
            }

            $eligible->push($agent);
        }

        return $eligible;
    }

    /**
     * Filter and deduplicate a list of User recipients.
     *
     * @param  iterable<int|string, User|null>  $users
     * @return Collection<int, User>
     */
    public function filterUsers(
        iterable $users,
        User|int|null $performedBy = null,
        string $type = '',
        bool $allowSelf = false
    ): Collection {
        $actorUserId = $this->resolveActorUserId($performedBy);
        $seenUserIds = [];
        $eligible = collect();

        foreach ($users as $user) {
            if (! $user instanceof User) {
                continue;
            }

            if (! $this->shouldNotifyUser($user, $actorUserId, $type, $allowSelf)) {
                continue;
            }

            $userId = (int) $user->id;
            if (isset($seenUserIds[$userId])) {
                continue;
            }

            $seenUserIds[$userId] = true;
            $eligible->push($user);
        }

        return $eligible;
    }

    /**
     * Filter and deduplicate active FCM device tokens.
     *
     * Excludes ALL devices belonging to the action-performing user (unless self-notification
     * is explicitly allowed) and removes duplicate tokens by hash/value.
     *
     * @param  Collection<int, AgentDeviceToken>  $tokens
     * @return Collection<int, AgentDeviceToken>
     */
    public function filterDeviceTokens(
        Collection $tokens,
        ?int $excludedUserId = null,
        bool $allowSelf = false
    ): Collection {
        $seenTokenHashes = [];

        return $tokens->filter(function (AgentDeviceToken $deviceToken) use ($excludedUserId, $allowSelf, &$seenTokenHashes): bool {
            $rawToken = trim((string) $deviceToken->token);
            if ($rawToken === '') {
                return false;
            }

            if (! $allowSelf && $excludedUserId !== null) {
                $tokenUserId = $deviceToken->user_id !== null ? (int) $deviceToken->user_id : null;
                if ($tokenUserId !== null && $tokenUserId === $excludedUserId) {
                    return false;
                }

                $agentUserId = $deviceToken->relationLoaded('agent') && $deviceToken->agent?->user_id !== null
                    ? (int) $deviceToken->agent->user_id
                    : null;
                if ($agentUserId !== null && $agentUserId === $excludedUserId) {
                    return false;
                }
            }

            $hash = ! empty($deviceToken->token_hash)
                ? (string) $deviceToken->token_hash
                : hash('sha256', $rawToken);

            if (isset($seenTokenHashes[$hash])) {
                return false;
            }

            $seenTokenHashes[$hash] = true;

            return true;
        })->values();
    }
}
