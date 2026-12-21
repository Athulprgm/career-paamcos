<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentNotification;
use App\Models\AuditLog;
use App\Models\CollectionAssignmentHistory;
use App\Models\CollectionCustomerAssignment;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\PigmiAgentSchemePermission;
use App\Models\PigmiAgentSetting;
use App\Models\PigmiCustomerAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CollectionAssignmentService
{
    public function __construct(
        private readonly AgentNotificationService $notificationService,
    ) {}

    /**
     * Get all active DepositScheme IDs that this agent is authorized to collect.
     *
     * @return array<int>
     */
    public function getAgentAuthorizedSchemeIds(Agent $agent): array
    {
        $setting = $agent->relationLoaded('pigmiSetting')
            ? $agent->getRelation('pigmiSetting')
            : $agent->pigmiSetting()->first();

        if (! $setting || ! $setting->is_pigmi_enabled) {
            return [];
        }

        if ($setting->allowsAllSchemes()) {
            return DepositScheme::query()
                ->where('status', DepositScheme::STATUS_ACTIVE)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return PigmiAgentSchemePermission::query()
            ->where('agent_id', $agent->id)
            ->where('is_enabled', true)
            ->whereHas('depositScheme', fn ($q) => $q->where('status', DepositScheme::STATUS_ACTIVE))
            ->pluck('deposit_scheme_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function isAgentAuthorizedForScheme(Agent $agent, int $schemeId): bool
    {
        return in_array($schemeId, $this->getAgentAuthorizedSchemeIds($agent), true);
    }

    /**
     * Get all PigmiCustomerAccount IDs assigned to this agent
     * (either directly via pigmi_customer_accounts.assigned_agent_id or via collection_customer_assignments).
     *
     * @return array<int>
     */
    public function getAgentAuthorizedPigmiAccountIds(Agent $agent): array
    {
        $directIds = PigmiCustomerAccount::query()
            ->where('assigned_agent_id', $agent->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allAccountCustomerIds = CollectionCustomerAssignment::query()
            ->where('agent_id', $agent->id)
            ->where('is_active', true)
            ->where('account_type', CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS)
            ->pluck('customer_id')
            ->all();

        $specificPigmiIds = CollectionCustomerAssignment::query()
            ->where('agent_id', $agent->id)
            ->where('is_active', true)
            ->where('account_type', CollectionCustomerAssignment::TYPE_PIGMI)
            ->whereNotNull('pigmi_customer_account_id')
            ->pluck('pigmi_customer_account_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $viaCustomerIds = empty($allAccountCustomerIds)
            ? []
            : PigmiCustomerAccount::query()
                ->whereIn('customer_id', $allAccountCustomerIds)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

        return array_values(array_unique(array_merge($directIds, $specificPigmiIds, $viaCustomerIds)));
    }

    /**
     * Get all Deposit IDs assigned to this agent (and matching authorized schemes).
     *
     * @return array<int>
     */
    public function getAgentAuthorizedDepositIds(Agent $agent): array
    {
        $authorizedSchemeIds = $this->getAgentAuthorizedSchemeIds($agent);
        if (empty($authorizedSchemeIds)) {
            return [];
        }

        $allAccountCustomerIds = CollectionCustomerAssignment::query()
            ->where('agent_id', $agent->id)
            ->where('is_active', true)
            ->where('account_type', CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS)
            ->pluck('customer_id')
            ->all();

        $specificDepositIds = CollectionCustomerAssignment::query()
            ->where('agent_id', $agent->id)
            ->where('is_active', true)
            ->where('account_type', CollectionCustomerAssignment::TYPE_DEPOSIT)
            ->whereNotNull('deposit_id')
            ->pluck('deposit_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $pigmiAssignedCustomerIds = PigmiCustomerAccount::query()
            ->where('assigned_agent_id', $agent->id)
            ->pluck('customer_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allAuthorizedCustomerIds = array_values(array_unique(array_merge(
            $allAccountCustomerIds,
            $pigmiAssignedCustomerIds
        )));

        $assignedToOtherDepositIds = CollectionCustomerAssignment::query()
            ->where('agent_id', '!=', $agent->id)
            ->where('is_active', true)
            ->where('account_type', CollectionCustomerAssignment::TYPE_DEPOSIT)
            ->whereNotNull('deposit_id')
            ->pluck('deposit_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $query = Deposit::query()
            ->whereIn('deposit_scheme_id', $authorizedSchemeIds)
            ->where(function ($q) use ($allAuthorizedCustomerIds, $specificDepositIds, $assignedToOtherDepositIds): void {
                if (! empty($allAuthorizedCustomerIds)) {
                    $q->where(function ($sub) use ($allAuthorizedCustomerIds, $assignedToOtherDepositIds): void {
                        $sub->whereIn('customer_id', $allAuthorizedCustomerIds);
                        if (! empty($assignedToOtherDepositIds)) {
                            $sub->whereNotIn('id', $assignedToOtherDepositIds);
                        }
                    });
                }
                if (! empty($specificDepositIds)) {
                    $q->orWhereIn('id', $specificDepositIds);
                }
                if (empty($allAuthorizedCustomerIds) && empty($specificDepositIds)) {
                    $q->whereRaw('1 = 0');
                }
            });

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function isAgentAuthorizedForPigmiAccount(Agent $agent, PigmiCustomerAccount $account): bool
    {
        if ((int) $account->assigned_agent_id === (int) $agent->id) {
            return true;
        }

        return CollectionCustomerAssignment::query()
            ->where('agent_id', $agent->id)
            ->where('is_active', true)
            ->where(function ($q) use ($account): void {
                $q->where(function ($sub) use ($account): void {
                    $sub->where('account_type', CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS)
                        ->where('customer_id', $account->customer_id);
                })->orWhere(function ($sub) use ($account): void {
                    $sub->where('account_type', CollectionCustomerAssignment::TYPE_PIGMI)
                        ->where('pigmi_customer_account_id', $account->id);
                });
            })
            ->exists();
    }

    public function isAgentAuthorizedForDeposit(Agent $agent, Deposit $deposit): bool
    {
        if (! $this->isAgentAuthorizedForScheme($agent, (int) $deposit->deposit_scheme_id)) {
            return false;
        }

        $hasAssignment = CollectionCustomerAssignment::query()
            ->where('agent_id', $agent->id)
            ->where('is_active', true)
            ->where(function ($q) use ($deposit): void {
                $q->where(function ($sub) use ($deposit): void {
                    $sub->where('account_type', CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS)
                        ->where('customer_id', $deposit->customer_id);
                })->orWhere(function ($sub) use ($deposit): void {
                    $sub->where('account_type', CollectionCustomerAssignment::TYPE_DEPOSIT)
                        ->where('deposit_id', $deposit->id);
                });
            })
            ->exists();

        if ($hasAssignment) {
            return true;
        }

        $assignedToOtherDeposit = CollectionCustomerAssignment::query()
            ->where('agent_id', '!=', $agent->id)
            ->where('is_active', true)
            ->where('account_type', CollectionCustomerAssignment::TYPE_DEPOSIT)
            ->where('deposit_id', $deposit->id)
            ->exists();

        if ($assignedToOtherDeposit) {
            return false;
        }

        return PigmiCustomerAccount::query()
            ->where('assigned_agent_id', $agent->id)
            ->where('customer_id', $deposit->customer_id)
            ->exists();
    }

    /**
     * Sync CollectionCustomerAssignment when an ACTIVE deposit has an assigned agent,
     * preserving any explicit Super Admin reassignment of that deposit to another agent.
     */
    public function syncDepositAgentAssignment(Deposit $deposit, ?User $actor = null, bool $reassignIfChanged = false): void
    {
        if ($deposit->status !== Deposit::STATUS_ACTIVE || ! $deposit->agent_id) {
            return;
        }

        $agent = Agent::find((int) $deposit->agent_id);
        if (! $agent || ! $agent->isActive()) {
            return;
        }

        DB::transaction(function () use ($deposit, $agent, $actor, $reassignIfChanged): void {
            $existingDepositAssignments = CollectionCustomerAssignment::where('deposit_id', $deposit->id)
                ->where('account_type', CollectionCustomerAssignment::TYPE_DEPOSIT)
                ->where('is_active', true)
                ->lockForUpdate()
                ->get();

            if ($existingDepositAssignments->isNotEmpty()) {
                $alreadyAssignedToSameAgent = $existingDepositAssignments->contains(
                    fn (CollectionCustomerAssignment $row): bool => (int) $row->agent_id === (int) $agent->id
                );

                if ($alreadyAssignedToSameAgent || ! $reassignIfChanged) {
                    return;
                }

                foreach ($existingDepositAssignments as $row) {
                    $row->update([
                        'is_active' => false,
                        'unassigned_by' => $actor?->id,
                        'unassigned_at' => now(),
                    ]);
                }
            } else {
                $hasAllAccountsForSameAgent = CollectionCustomerAssignment::where('customer_id', $deposit->customer_id)
                    ->where('agent_id', $agent->id)
                    ->where('account_type', CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS)
                    ->where('is_active', true)
                    ->exists();

                if ($hasAllAccountsForSameAgent) {
                    return;
                }
            }

            CollectionCustomerAssignment::create([
                'agent_id' => $agent->id,
                'customer_id' => $deposit->customer_id,
                'account_type' => CollectionCustomerAssignment::TYPE_DEPOSIT,
                'deposit_id' => $deposit->id,
                'is_active' => true,
                'assigned_by' => $actor?->id,
                'assigned_at' => now(),
                'notes' => 'Auto-synced from active deposit assignment',
            ]);

            CollectionAssignmentHistory::create([
                'customer_id' => $deposit->customer_id,
                'account_type' => 'DEPOSIT',
                'deposit_id' => $deposit->id,
                'previous_agent_id' => null,
                'new_agent_id' => $agent->id,
                'action' => CollectionAssignmentHistory::ACTION_AUTO_ASSIGNED,
                'performed_by' => $actor?->id,
                'reason' => 'Auto-synced on active deposit assignment',
            ]);
        });
    }

    /**
     * Assign a customer (all accounts or selected Pigmi/Deposit accounts) to a collection agent.
     * Exclusive to Super Admin.
     *
     * @param  array{assign_all?: bool, assign_pigmi?: bool, deposit_ids?: array<int>, reason?: string|null}  $options
     */
    public function assignCustomerToAgent(Customer $customer, Agent $agent, array $options, User $actor): void
    {
        if (! $actor->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'authorization' => 'Only Super Admin can manage customer assignments.',
            ]);
        }

        $setting = PigmiAgentSetting::where('agent_id', $agent->id)->first();
        if (! $agent->isActive() || ! $setting || ! $setting->is_pigmi_enabled) {
            throw ValidationException::withMessages([
                'agent_id' => "Agent '{$agent->name}' must be active and enabled for collection.",
            ]);
        }

        $assignAll = (bool) ($options['assign_all'] ?? true);
        $assignPigmi = (bool) ($options['assign_pigmi'] ?? false);
        $depositIds = array_values(array_unique(array_map('intval', $options['deposit_ids'] ?? [])));
        $reason = isset($options['reason']) ? trim((string) $options['reason']) : null;

        DB::transaction(function () use ($customer, $agent, $assignAll, $assignPigmi, $depositIds, $reason, $actor): void {
            $now = now();
            $previousAgentIds = [];

            if ($assignAll) {
                // Deactivate all existing active assignments for this customer
                $existing = CollectionCustomerAssignment::where('customer_id', $customer->id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->get();

                foreach ($existing as $row) {
                    if ((int) $row->agent_id !== (int) $agent->id) {
                        $previousAgentIds[] = (int) $row->agent_id;
                    }
                    $row->update([
                        'is_active' => false,
                        'unassigned_by' => $actor->id,
                        'unassigned_at' => $now,
                    ]);
                }

                // Also update PigmiCustomerAccount if present
                $pigmiAccount = PigmiCustomerAccount::where('customer_id', $customer->id)->lockForUpdate()->first();
                $prevPigmiAgentId = $pigmiAccount?->assigned_agent_id ? (int) $pigmiAccount->assigned_agent_id : null;
                if ($prevPigmiAgentId && $prevPigmiAgentId !== (int) $agent->id) {
                    $previousAgentIds[] = $prevPigmiAgentId;
                }
                if ($pigmiAccount) {
                    $pigmiAccount->update([
                        'assigned_agent_id' => $agent->id,
                        'assigned_by' => $actor->id,
                        'assigned_at' => $now,
                    ]);
                }

                CollectionCustomerAssignment::create([
                    'agent_id' => $agent->id,
                    'customer_id' => $customer->id,
                    'account_type' => CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS,
                    'is_active' => true,
                    'assigned_by' => $actor->id,
                    'assigned_at' => $now,
                    'notes' => $reason,
                ]);

                $prevAgentId = ! empty($previousAgentIds) ? $previousAgentIds[0] : $prevPigmiAgentId;
                $action = ($prevAgentId && $prevAgentId !== (int) $agent->id)
                    ? CollectionAssignmentHistory::ACTION_REASSIGNED
                    : CollectionAssignmentHistory::ACTION_ASSIGNED;

                CollectionAssignmentHistory::create([
                    'customer_id' => $customer->id,
                    'account_type' => 'CUSTOMER',
                    'pigmi_customer_account_id' => $pigmiAccount?->id,
                    'previous_agent_id' => $prevAgentId,
                    'new_agent_id' => $agent->id,
                    'action' => $action,
                    'performed_by' => $actor->id,
                    'reason' => $reason,
                ]);
            } else {
                // Deactivate any ALL_ACCOUNTS assignment so granular assignments take over cleanly
                CollectionCustomerAssignment::where('customer_id', $customer->id)
                    ->where('account_type', CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS)
                    ->where('is_active', true)
                    ->update([
                        'is_active' => false,
                        'unassigned_by' => $actor->id,
                        'unassigned_at' => $now,
                    ]);

                if ($assignPigmi) {
                    $pigmiAccount = PigmiCustomerAccount::where('customer_id', $customer->id)->lockForUpdate()->first();
                    if ($pigmiAccount) {
                        $prevPigmiAgentId = $pigmiAccount->assigned_agent_id ? (int) $pigmiAccount->assigned_agent_id : null;
                        if ($prevPigmiAgentId && $prevPigmiAgentId !== (int) $agent->id) {
                            $previousAgentIds[] = $prevPigmiAgentId;
                        }

                        CollectionCustomerAssignment::where('customer_id', $customer->id)
                            ->where('account_type', CollectionCustomerAssignment::TYPE_PIGMI)
                            ->where('is_active', true)
                            ->update([
                                'is_active' => false,
                                'unassigned_by' => $actor->id,
                                'unassigned_at' => $now,
                            ]);

                        $pigmiAccount->update([
                            'assigned_agent_id' => $agent->id,
                            'assigned_by' => $actor->id,
                            'assigned_at' => $now,
                        ]);

                        CollectionCustomerAssignment::create([
                            'agent_id' => $agent->id,
                            'customer_id' => $customer->id,
                            'account_type' => CollectionCustomerAssignment::TYPE_PIGMI,
                            'pigmi_customer_account_id' => $pigmiAccount->id,
                            'is_active' => true,
                            'assigned_by' => $actor->id,
                            'assigned_at' => $now,
                            'notes' => $reason,
                        ]);

                        CollectionAssignmentHistory::create([
                            'customer_id' => $customer->id,
                            'account_type' => 'PIGMI',
                            'pigmi_customer_account_id' => $pigmiAccount->id,
                            'previous_agent_id' => $prevPigmiAgentId,
                            'new_agent_id' => $agent->id,
                            'action' => ($prevPigmiAgentId && $prevPigmiAgentId !== (int) $agent->id)
                                ? CollectionAssignmentHistory::ACTION_REASSIGNED
                                : CollectionAssignmentHistory::ACTION_ASSIGNED,
                            'performed_by' => $actor->id,
                            'reason' => $reason,
                        ]);
                    }
                }

                foreach ($depositIds as $depositId) {
                    $deposit = Deposit::where('customer_id', $customer->id)->find($depositId);
                    if (! $deposit) {
                        continue;
                    }

                    $existingDepositAssign = CollectionCustomerAssignment::where('deposit_id', $deposit->id)
                        ->where('account_type', CollectionCustomerAssignment::TYPE_DEPOSIT)
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->first();

                    $prevDepAgentId = $existingDepositAssign?->agent_id ? (int) $existingDepositAssign->agent_id : null;
                    if ($prevDepAgentId && $prevDepAgentId !== (int) $agent->id) {
                        $previousAgentIds[] = $prevDepAgentId;
                    }

                    if ($existingDepositAssign) {
                        $existingDepositAssign->update([
                            'is_active' => false,
                            'unassigned_by' => $actor->id,
                            'unassigned_at' => $now,
                        ]);
                    }

                    CollectionCustomerAssignment::create([
                        'agent_id' => $agent->id,
                        'customer_id' => $customer->id,
                        'account_type' => CollectionCustomerAssignment::TYPE_DEPOSIT,
                        'deposit_id' => $deposit->id,
                        'is_active' => true,
                        'assigned_by' => $actor->id,
                        'assigned_at' => $now,
                        'notes' => $reason,
                    ]);

                    CollectionAssignmentHistory::create([
                        'customer_id' => $customer->id,
                        'account_type' => 'DEPOSIT',
                        'deposit_id' => $deposit->id,
                        'previous_agent_id' => $prevDepAgentId,
                        'new_agent_id' => $agent->id,
                        'action' => ($prevDepAgentId && $prevDepAgentId !== (int) $agent->id)
                            ? CollectionAssignmentHistory::ACTION_REASSIGNED
                            : CollectionAssignmentHistory::ACTION_ASSIGNED,
                        'performed_by' => $actor->id,
                        'reason' => $reason,
                    ]);
                }
            }

            AuditLog::record(
                event: 'collection_customer_assigned',
                description: "Assigned customer [{$customer->name}] ({$customer->customer_number}) to agent [{$agent->name}] ({$agent->agent_id}).",
                auditable: $customer,
                newValues: [
                    'agent_id' => $agent->id,
                    'assign_all' => $assignAll,
                    'assign_pigmi' => $assignPigmi,
                    'deposit_ids' => $depositIds,
                ],
                branchId: $customer->branch_id,
                user: $actor
            );

            // Notify new agent (avoid self-notification)
            if ((int) $agent->user_id !== (int) $actor->id) {
                $this->notificationService->notify(
                    agent: $agent,
                    category: AgentNotification::CATEGORY_PIGMI,
                    type: 'customer_assigned',
                    title: 'New Customer Assigned',
                    body: "Customer {$customer->name} ({$customer->customer_number}) has been assigned to you for collection.",
                    entityType: Customer::class,
                    entityId: $customer->id,
                    linkRoute: '/pigmi',
                    performedBy: $actor
                );
            }

            // Notify previous agents of reassignment
            foreach (array_unique($previousAgentIds) as $prevId) {
                if ($prevId === (int) $agent->id) {
                    continue;
                }
                $prevAgent = Agent::find($prevId);
                if ($prevAgent && (int) $prevAgent->user_id !== (int) $actor->id) {
                    $this->notificationService->notify(
                        agent: $prevAgent,
                        category: AgentNotification::CATEGORY_PIGMI,
                        type: 'customer_reassigned',
                        title: 'Customer Reassigned',
                        body: "Customer {$customer->name} ({$customer->customer_number}) has been reassigned to another agent.",
                        entityType: Customer::class,
                        entityId: $customer->id,
                        linkRoute: '/pigmi',
                        performedBy: $actor
                    );
                }
            }
        });
    }

    /**
     * Bulk assign multiple customers (all accounts) to a collection agent.
     */
    public function bulkAssignCustomers(array $customerIds, Agent $agent, ?string $reason, User $actor): int
    {
        $count = 0;
        $customers = Customer::whereIn('id', $customerIds)->get();
        foreach ($customers as $customer) {
            $this->assignCustomerToAgent($customer, $agent, [
                'assign_all' => true,
                'reason' => $reason,
            ], $actor);
            $count++;
        }

        return $count;
    }

    /**
     * Remove customer assignment(s) immediately revoking agent access.
     */
    public function removeCustomerAssignment(Customer $customer, ?int $agentId = null, ?int $depositId = null, ?string $reason = null, ?User $actor = null): void
    {
        $actor = $actor ?? auth()->user();
        if (! $actor || ! $actor->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'authorization' => 'Only Super Admin can remove customer assignments.',
            ]);
        }

        DB::transaction(function () use ($customer, $agentId, $depositId, $reason, $actor): void {
            $now = now();
            $query = CollectionCustomerAssignment::where('customer_id', $customer->id)
                ->where('is_active', true)
                ->lockForUpdate();

            if ($agentId !== null) {
                $query->where('agent_id', $agentId);
            }
            if ($depositId !== null) {
                $query->where('deposit_id', $depositId);
            }

            $rows = $query->get();
            $affectedAgentIds = [];

            foreach ($rows as $row) {
                $affectedAgentIds[] = (int) $row->agent_id;
                $row->update([
                    'is_active' => false,
                    'unassigned_by' => $actor->id,
                    'unassigned_at' => $now,
                ]);

                CollectionAssignmentHistory::create([
                    'customer_id' => $customer->id,
                    'account_type' => $row->account_type === CollectionCustomerAssignment::TYPE_DEPOSIT ? 'DEPOSIT' : ($row->account_type === CollectionCustomerAssignment::TYPE_PIGMI ? 'PIGMI' : 'CUSTOMER'),
                    'pigmi_customer_account_id' => $row->pigmi_customer_account_id,
                    'deposit_id' => $row->deposit_id,
                    'previous_agent_id' => $row->agent_id,
                    'new_agent_id' => null,
                    'action' => CollectionAssignmentHistory::ACTION_REMOVED,
                    'performed_by' => $actor->id,
                    'reason' => $reason,
                ]);
            }

            if ($depositId === null) {
                $pigmiAccount = PigmiCustomerAccount::where('customer_id', $customer->id)->lockForUpdate()->first();
                if ($pigmiAccount && $pigmiAccount->assigned_agent_id && ($agentId === null || (int) $pigmiAccount->assigned_agent_id === $agentId)) {
                    $prevId = (int) $pigmiAccount->assigned_agent_id;
                    $affectedAgentIds[] = $prevId;
                    $pigmiAccount->update(['assigned_agent_id' => null]);

                    if ($rows->isEmpty()) {
                        CollectionAssignmentHistory::create([
                            'customer_id' => $customer->id,
                            'account_type' => 'PIGMI',
                            'pigmi_customer_account_id' => $pigmiAccount->id,
                            'previous_agent_id' => $prevId,
                            'new_agent_id' => null,
                            'action' => CollectionAssignmentHistory::ACTION_REMOVED,
                            'performed_by' => $actor->id,
                            'reason' => $reason,
                        ]);
                    }
                }
            }

            AuditLog::record(
                event: 'collection_customer_unassigned',
                description: "Removed collection assignment for customer [{$customer->name}] ({$customer->customer_number}).",
                auditable: $customer,
                oldValues: ['affected_agent_ids' => array_values(array_unique($affectedAgentIds)), 'deposit_id' => $depositId],
                branchId: $customer->branch_id,
                user: $actor
            );

            foreach (array_unique($affectedAgentIds) as $prevId) {
                $prevAgent = Agent::find($prevId);
                if ($prevAgent && (int) $prevAgent->user_id !== (int) $actor->id) {
                    $this->notificationService->notify(
                        agent: $prevAgent,
                        category: AgentNotification::CATEGORY_PIGMI,
                        type: 'customer_reassigned',
                        title: 'Customer Assignment Removed',
                        body: "Your collection access for {$customer->name} ({$customer->customer_number}) has been removed.",
                        entityType: Customer::class,
                        entityId: $customer->id,
                        linkRoute: '/pigmi',
                        performedBy: $actor
                    );
                }
            }
        });
    }
}
