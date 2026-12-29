<?php

namespace App\Services;

use App\Mail\AccountWelcomeMail;
use App\Mail\PigmiCollectionInvoiceMail;
use App\Models\Agent;
use App\Models\AgentNotification;
use App\Models\AuditLog;
use App\Models\CareerLevel;
use App\Models\CollectionAssignmentHistory;
use App\Models\CollectionCustomerAssignment;
use App\Models\CollectionPayment;
use App\Models\Commission;
use App\Models\CommissionRankAllocation;
use App\Models\Customer;
use App\Models\CustomerKyc;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\MailDeliveryLog;
use App\Models\PigmiAgentSchemePermission;
use App\Models\PigmiAgentSetting;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\PigmiCustomerLedger;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PigmiCollectionService
{
    public function __construct(
        protected NumberingService $numberingService,
        protected PigmiQrService $qrService,
        protected AgentNotificationService $notificationService,
        protected ?UpiPaymentValidationService $upiValidation = null
    ) {
        $this->upiValidation ??= app(UpiPaymentValidationService::class);
    }

    /**
     * Option A: Activate or update Pigmi Collection on an existing Agent.
     *
     * @param  array<string, mixed>  $limits
     * @param  array<int, array<string, mixed>>  $customerAssignments
     */
    public function activateExistingAgent(
        Agent $agent,
        array $limits,
        array $customerAssignments = [],
        ?User $actor = null
    ): PigmiAgentSetting {
        $actor = $actor ?? auth()->user();

        if (! $agent->isActive()) {
            throw ValidationException::withMessages([
                'agent_id' => "Agent '{$agent->name}' is not active. Only active agents can be enabled for Pigmi Collection.",
            ]);
        }

        return DB::transaction(function () use ($agent, $limits, $customerAssignments, $actor): PigmiAgentSetting {
            $existing = PigmiAgentSetting::where('agent_id', $agent->id)->lockForUpdate()->first();
            $enabled = array_key_exists('is_pigmi_enabled', $limits) ? (bool) $limits['is_pigmi_enabled'] : true;

            $setting = PigmiAgentSetting::updateOrCreate(
                ['agent_id' => $agent->id],
                [
                    'is_pigmi_enabled' => $enabled,
                    // Preserve pigmi_only flag if this agent was originally created as dedicated Pigmi-only
                    'is_pigmi_only' => $existing ? (bool) $existing->is_pigmi_only : false,
                    'allow_cash' => array_key_exists('allow_cash', $limits) ? (bool) $limits['allow_cash'] : ($existing?->allow_cash ?? true),
                    'allow_upi' => array_key_exists('allow_upi', $limits) ? (bool) $limits['allow_upi'] : ($existing?->allow_upi ?? true),
                    'allow_new_customer_registration' => array_key_exists('allow_new_customer_registration', $limits) ? (bool) $limits['allow_new_customer_registration'] : ($existing?->allow_new_customer_registration ?? true),
                    'auto_assign_registered_customers' => array_key_exists('auto_assign_registered_customers', $limits) ? (bool) $limits['auto_assign_registered_customers'] : ($existing?->auto_assign_registered_customers ?? true),
                    'pigmi_daily_enabled' => array_key_exists('pigmi_daily_enabled', $limits) ? (bool) $limits['pigmi_daily_enabled'] : ($existing?->pigmi_daily_enabled ?? true),
                    'allow_all_schemes' => array_key_exists('allow_all_schemes', $limits) ? (bool) $limits['allow_all_schemes'] : ($existing?->allow_all_schemes ?? true),
                    'per_transaction_limit' => $this->normalizeLimitFloat($limits, 'per_transaction_limit', $existing?->per_transaction_limit !== null ? (float) $existing->per_transaction_limit : null),
                    'daily_collection_limit' => $this->normalizeLimitFloat($limits, 'daily_collection_limit', $existing?->daily_collection_limit !== null ? (float) $existing->daily_collection_limit : null),
                    'monthly_collection_limit' => $this->normalizeLimitFloat($limits, 'monthly_collection_limit', $existing?->monthly_collection_limit !== null ? (float) $existing->monthly_collection_limit : null),
                    'daily_transaction_limit' => $this->normalizeLimitInt($limits, 'daily_transaction_limit', $existing?->daily_transaction_limit !== null ? (int) $existing->daily_transaction_limit : null),
                    'configured_by' => $actor?->id,
                    'activated_at' => $enabled ? ($existing?->activated_at ?? now()) : $existing?->activated_at,
                    'notes' => isset($limits['notes']) ? trim((string) $limits['notes']) : $existing?->notes,
                ]
            );

            if (array_key_exists('scheme_ids', $limits) && is_array($limits['scheme_ids'])) {
                $this->syncAgentSchemePermissions($agent, $limits['scheme_ids'], $actor);
            }

            $this->assignCustomersToAgent($agent, $customerAssignments, $actor);

            if (array_key_exists('scheme_ids', $limits) && is_array($limits['scheme_ids'])) {
                $this->syncAgentSchemePermissions($agent, $limits['scheme_ids'], $actor);
            }

            AuditLog::record(
                event: 'pigmi_agent_activated',
                description: "Configured Pigmi Collection for existing agent [{$agent->name}] ({$agent->agent_id}). Enabled: ".($enabled ? 'Yes' : 'No').'.',
                auditable: $setting,
                newValues: $setting->only([
                    'agent_id', 'is_pigmi_enabled', 'is_pigmi_only',
                    'per_transaction_limit', 'daily_collection_limit',
                    'monthly_collection_limit', 'daily_transaction_limit',
                ]),
                branchId: $agent->branch_id,
                user: $actor
            );

            return $setting;
        });
    }

    /**
     * Option B: Create a dedicated new Pigmi Collection Agent (User + Agent + Pigmi-only settings).
     *
     * @param  array<string, mixed>  $agentData
     * @param  array<string, mixed>  $limits
     * @param  array<int, array<string, mixed>>  $customerAssignments
     * @return array{agent: Agent, user: User, setting: PigmiAgentSetting, raw_password: string, email_dispatched: bool}
     */
    public function createDedicatedCollectionAgent(
        array $agentData,
        array $limits,
        array $customerAssignments = [],
        bool $sendWelcomeEmail = true,
        ?User $actor = null
    ): array {
        $actor = $actor ?? auth()->user();

        $rawPassword = ! empty($agentData['password'])
            ? (string) $agentData['password']
            : PasswordGeneratorService::generate(10);

        $defaultRank = ! empty($agentData['rank_id'])
            ? CareerLevel::find($agentData['rank_id'])
            : (CareerLevel::orderBy('level', 'asc')->first());

        if (! $defaultRank) {
            throw ValidationException::withMessages([
                'rank_id' => 'No active Agent Rank found in the system. Please configure at least one rank first.',
            ]);
        }

        $result = DB::transaction(function () use ($agentData, $limits, $customerAssignments, $rawPassword, $defaultRank, $actor): array {
            $agentCode = ! empty($agentData['agent_id'])
                ? trim((string) $agentData['agent_id'])
                : Agent::generateAgentId($agentData['name'], $agentData['joining_date'] ?? now()->toDateString());

            if (! empty($agentData['agent_id'])) {
                $this->numberingService->recordUsage('agent', $agentCode);
            }

            $agentRole = Role::firstOrCreate(['slug' => 'agent'], [
                'name' => 'Agent',
                'description' => 'Field / Pigmi Collection Agent account.',
                'status' => 'active',
            ]);

            $branchId = ! empty($agentData['branch_id']) ? (int) $agentData['branch_id'] : null;

            $user = User::create([
                'name' => trim((string) $agentData['name']),
                'email' => trim((string) $agentData['email']),
                'password' => Hash::make($rawPassword),
                'branch_id' => $branchId,
                'email_verified_at' => now(),
            ]);
            $user->roles()->syncWithoutDetaching([$agentRole->id]);

            $agent = Agent::create([
                'user_id' => $user->id,
                'name' => trim((string) $agentData['name']),
                'agent_id' => $agentCode,
                'member_code' => $agentCode,
                'email' => trim((string) $agentData['email']),
                'password' => Hash::make($rawPassword),
                'phone' => trim((string) $agentData['phone']),
                'place' => isset($agentData['place']) ? trim((string) $agentData['place']) : null,
                'address' => isset($agentData['address']) ? trim((string) $agentData['address']) : null,
                'branch_id' => $branchId,
                'rank_id' => $defaultRank->id,
                'parent_agent_id' => Agent::getDeputyDirectorAgent()?->id,
                'joining_date' => ! empty($agentData['joining_date']) ? $agentData['joining_date'] : now()->toDateString(),
                'status' => Agent::STATUS_ACTIVE,
            ]);

            $agent->saveViewablePassword($rawPassword);

            $setting = PigmiAgentSetting::create([
                'agent_id' => $agent->id,
                'is_pigmi_enabled' => true,
                'is_pigmi_only' => true,
                'allow_cash' => array_key_exists('allow_cash', $limits) ? (bool) $limits['allow_cash'] : true,
                'allow_upi' => array_key_exists('allow_upi', $limits) ? (bool) $limits['allow_upi'] : true,
                'allow_new_customer_registration' => array_key_exists('allow_new_customer_registration', $limits) ? (bool) $limits['allow_new_customer_registration'] : true,
                'auto_assign_registered_customers' => array_key_exists('auto_assign_registered_customers', $limits) ? (bool) $limits['auto_assign_registered_customers'] : true,
                'pigmi_daily_enabled' => array_key_exists('pigmi_daily_enabled', $limits) ? (bool) $limits['pigmi_daily_enabled'] : true,
                'allow_all_schemes' => array_key_exists('allow_all_schemes', $limits) ? (bool) $limits['allow_all_schemes'] : true,
                'per_transaction_limit' => $this->normalizeLimitFloat($limits, 'per_transaction_limit'),
                'daily_collection_limit' => $this->normalizeLimitFloat($limits, 'daily_collection_limit'),
                'monthly_collection_limit' => $this->normalizeLimitFloat($limits, 'monthly_collection_limit'),
                'daily_transaction_limit' => $this->normalizeLimitInt($limits, 'daily_transaction_limit'),
                'configured_by' => $actor?->id,
                'activated_at' => now(),
                'notes' => isset($limits['notes']) ? trim((string) $limits['notes']) : 'Dedicated Pigmi Collection Agent',
            ]);

            if (array_key_exists('scheme_ids', $limits) && is_array($limits['scheme_ids'])) {
                $this->syncAgentSchemePermissions($agent, $limits['scheme_ids'], $actor);
            }

            $this->assignCustomersToAgent($agent, $customerAssignments, $actor);

            if (array_key_exists('scheme_ids', $limits) && is_array($limits['scheme_ids'])) {
                $this->syncAgentSchemePermissions($agent, $limits['scheme_ids'], $actor);
            }

            AuditLog::record(
                event: 'pigmi_collection_agent_created',
                description: "Created dedicated Pigmi Collection Agent [{$agent->name}] ({$agent->agent_id}) with Pigmi-only permissions.",
                auditable: $agent,
                newValues: [
                    'agent_id' => $agent->agent_id,
                    'email' => $agent->email,
                    'is_pigmi_only' => true,
                    'per_transaction_limit' => $setting->per_transaction_limit,
                    'daily_collection_limit' => $setting->daily_collection_limit,
                    'monthly_collection_limit' => $setting->monthly_collection_limit,
                    'daily_transaction_limit' => $setting->daily_transaction_limit,
                ],
                branchId: $agent->branch_id,
                user: $actor
            );

            return [
                'agent' => $agent,
                'user' => $user,
                'setting' => $setting,
                'raw_password' => $rawPassword,
            ];
        });

        $emailDispatched = false;
        if ($sendWelcomeEmail && ! empty($result['agent']->email)) {
            $agent = $result['agent']->loadMissing(['branch', 'rank']);
            $magicUrl = $agent->generateLoginLink();
            $loginUrl = route('agent.login');
            $sendMail = function () use ($agent, $rawPassword, $loginUrl, $magicUrl): void {
                try {
                    Mail::to($agent->email)->send(new AccountWelcomeMail(
                        recipientName: $agent->name,
                        accountType: 'Pigmi Collection Agent',
                        loginEmail: $agent->email,
                        rawPassword: $rawPassword,
                        loginUrl: $loginUrl,
                        identifier: $agent->agent_id,
                        branchName: $agent->branch?->name,
                        roleOrRank: 'Pigmi Collection Agent',
                        customMessage: 'Your dedicated Pigmi Collection Agent account has been provisioned. Sign in on the MultiCred Field Agent mobile app using your Agent ID or email and password below.',
                        magicLoginUrl: $magicUrl
                    ));
                } catch (\Throwable $e) {
                    Log::warning("Could not dispatch Pigmi agent welcome email to [{$agent->email}]: ".$e->getMessage());
                }
            };

            if (app()->runningUnitTests() || in_array(config('mail.default'), ['array', 'log'], true)) {
                $sendMail();
            } else {
                dispatch($sendMail)->afterResponse();
            }
            $emailDispatched = true;
        }

        $result['email_dispatched'] = $emailDispatched;

        return $result;
    }

    /**
     * Assign customers to a collection agent. Only supplied values are sent, so moving a customer
     * keeps their account status and daily expected amount; new accounts start active.
     *
     * @param  array<int, array<string, mixed>>  $assignments
     */
    protected function assignCustomersToAgent(Agent $agent, array $assignments, ?User $actor): void
    {
        foreach ($assignments as $assignment) {
            $supplied = array_filter(
                Arr::only($assignment, ['target_amount', 'daily_expected_amount']),
                fn (mixed $value): bool => $value !== null && $value !== ''
            );

            $this->enrollOrUpdateCustomerAccount(
                Customer::findOrFail((int) $assignment['customer_id']),
                ['assigned_agent_id' => $agent->id] + $supplied,
                $actor
            );
        }
    }

    /**
     * Update an agent's Pigmi Collection limits and enabled state.
     *
     * @param  array<string, mixed>  $limits
     */
    public function updateAgentLimits(Agent $agent, array $limits, ?User $actor = null): PigmiAgentSetting
    {
        $actor = $actor ?? auth()->user();

        return DB::transaction(function () use ($agent, $limits, $actor): PigmiAgentSetting {
            $setting = PigmiAgentSetting::where('agent_id', $agent->id)->lockForUpdate()->first();
            $oldValues = $setting?->only([
                'is_pigmi_enabled', 'per_transaction_limit', 'daily_collection_limit',
                'monthly_collection_limit', 'daily_transaction_limit',
            ]);

            $enabled = (bool) ($limits['is_pigmi_enabled'] ?? false);

            $updated = PigmiAgentSetting::updateOrCreate(
                ['agent_id' => $agent->id],
                [
                    'is_pigmi_enabled' => $enabled,
                    'is_pigmi_only' => $setting ? (bool) $setting->is_pigmi_only : false,
                    'allow_cash' => array_key_exists('allow_cash', $limits) ? (bool) $limits['allow_cash'] : ($setting?->allow_cash ?? true),
                    'allow_upi' => array_key_exists('allow_upi', $limits) ? (bool) $limits['allow_upi'] : ($setting?->allow_upi ?? true),
                    'allow_new_customer_registration' => array_key_exists('allow_new_customer_registration', $limits) ? (bool) $limits['allow_new_customer_registration'] : ($setting?->allow_new_customer_registration ?? true),
                    'auto_assign_registered_customers' => array_key_exists('auto_assign_registered_customers', $limits) ? (bool) $limits['auto_assign_registered_customers'] : ($setting?->auto_assign_registered_customers ?? true),
                    'pigmi_daily_enabled' => array_key_exists('pigmi_daily_enabled', $limits) ? (bool) $limits['pigmi_daily_enabled'] : ($setting?->pigmi_daily_enabled ?? true),
                    'allow_all_schemes' => array_key_exists('allow_all_schemes', $limits) ? (bool) $limits['allow_all_schemes'] : ($setting?->allow_all_schemes ?? true),
                    'per_transaction_limit' => $this->normalizeLimitFloat($limits, 'per_transaction_limit', $setting?->per_transaction_limit !== null ? (float) $setting->per_transaction_limit : null),
                    'daily_collection_limit' => $this->normalizeLimitFloat($limits, 'daily_collection_limit', $setting?->daily_collection_limit !== null ? (float) $setting->daily_collection_limit : null),
                    'monthly_collection_limit' => $this->normalizeLimitFloat($limits, 'monthly_collection_limit', $setting?->monthly_collection_limit !== null ? (float) $setting->monthly_collection_limit : null),
                    'daily_transaction_limit' => $this->normalizeLimitInt($limits, 'daily_transaction_limit', $setting?->daily_transaction_limit !== null ? (int) $setting->daily_transaction_limit : null),
                    'configured_by' => $actor?->id,
                    'activated_at' => $enabled ? ($setting?->activated_at ?? now()) : $setting?->activated_at,
                    'notes' => array_key_exists('notes', $limits) ? trim((string) $limits['notes']) : $setting?->notes,
                ]
            );

            if (array_key_exists('scheme_ids', $limits) && is_array($limits['scheme_ids'])) {
                $this->syncAgentSchemePermissions($agent, $limits['scheme_ids'], $actor);
            }

            AuditLog::record(
                event: 'pigmi_agent_limits_updated',
                description: "Updated Pigmi limits for agent [{$agent->name}] ({$agent->agent_id}).",
                auditable: $updated,
                oldValues: $oldValues,
                newValues: $updated->only([
                    'is_pigmi_enabled', 'per_transaction_limit', 'daily_collection_limit',
                    'monthly_collection_limit', 'daily_transaction_limit',
                ]),
                branchId: $agent->branch_id,
                user: $actor
            );

            try {
                $this->notificationService->notify(
                    agent: $agent,
                    category: AgentNotification::CATEGORY_PIGMI,
                    type: 'pigmi_limits_updated',
                    title: $enabled ? 'Collection Permissions & Limits Updated' : 'Collection Permission Disabled',
                    body: $enabled
                        ? 'Your collection permissions or transaction limits have been updated by administration.'
                        : 'Your Pigmi collection access has been disabled by administration.',
                    entityType: PigmiAgentSetting::class,
                    entityId: $updated->id,
                    linkRoute: '/pigmi',
                    webLink: route('agent.pigmi.dashboard'),
                    meta: $enabled ? 'ENABLED' : 'DISABLED',
                    performedBy: $actor
                );
            } catch (\Throwable $e) {
                Log::warning("Pigmi limits notification error for agent {$agent->id}: {$e->getMessage()}");
            }

            return $updated;
        });
    }

    /**
     * Sync per-scheme collection permissions for an agent.
     *
     * @param  array<int>  $schemeIds
     */
    public function syncAgentSchemePermissions(Agent $agent, array $schemeIds, ?User $actor = null): void
    {
        $actor = $actor ?? auth()->user();
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $schemeIds))));

        PigmiAgentSchemePermission::where('agent_id', $agent->id)->delete();

        foreach ($cleanIds as $schemeId) {
            PigmiAgentSchemePermission::create([
                'agent_id' => $agent->id,
                'deposit_scheme_id' => $schemeId,
                'is_enabled' => true,
                'configured_by' => $actor?->id,
            ]);
        }
    }

    /**
     * Enroll an existing customer into Pigmi Collection or update their agent assignment / balance target.
     *
     * @param  array<string, mixed>  $data
     */
    public function enrollOrUpdateCustomerAccount(Customer $customer, array $data, ?User $actor = null): PigmiCustomerAccount
    {
        $actor = $actor ?? auth()->user();

        return DB::transaction(function () use ($customer, $data, $actor): PigmiCustomerAccount {
            $account = PigmiCustomerAccount::withTrashed()
                ->where('customer_id', $customer->id)
                ->lockForUpdate()
                ->first();

            if ($account && $account->trashed()) {
                $account->restore();
            }

            $assignedAgentId = array_key_exists('assigned_agent_id', $data)
                ? (! empty($data['assigned_agent_id']) ? (int) $data['assigned_agent_id'] : null)
                : ($account?->assigned_agent_id ?? $customer->agent_id);

            $verifiedTotal = (float) ($account?->total_verified_deposits ?? 0.00);

            if (array_key_exists('target_amount', $data) && $data['target_amount'] !== null && $data['target_amount'] !== '') {
                $targetAmount = round((float) $data['target_amount'], 2);
                if ($targetAmount <= 0) {
                    $targetAmount = 0.00;
                    $outstanding = 0.00;
                } else {
                    if ($targetAmount < $verifiedTotal) {
                        throw ValidationException::withMessages([
                            'target_amount' => 'Target amount (₹'.number_format($targetAmount, 2).') cannot be less than already verified deposits (₹'.number_format($verifiedTotal, 2).').',
                        ]);
                    }
                    $outstanding = round($targetAmount - $verifiedTotal, 2);
                }
            } elseif (array_key_exists('outstanding_balance', $data) && $data['outstanding_balance'] !== null && $data['outstanding_balance'] !== '') {
                $outstanding = max(0.00, round((float) $data['outstanding_balance'], 2));
                $targetAmount = round($verifiedTotal + $outstanding, 2);
            } elseif ($account) {
                $targetAmount = (float) $account->target_amount;
                $outstanding = max(0.00, round($targetAmount - $verifiedTotal, 2));
            } else {
                // Pigmi accounts are independent of Deposits; default to open-ended daily Pigmi
                $targetAmount = 0.00;
                $outstanding = 0.00;
            }

            $status = strtoupper((string) ($data['status'] ?? $account?->status ?? PigmiCustomerAccount::STATUS_ACTIVE));
            if ($targetAmount > 0 && $outstanding <= 0 && $verifiedTotal > 0 && ! array_key_exists('status', $data)) {
                $status = PigmiCustomerAccount::STATUS_COMPLETED;
            }

            $depositId = array_key_exists('deposit_id', $data)
                ? (! empty($data['deposit_id']) ? (int) $data['deposit_id'] : null)
                : $account?->deposit_id;

            $depositSchemeId = array_key_exists('deposit_scheme_id', $data)
                ? (! empty($data['deposit_scheme_id']) ? (int) $data['deposit_scheme_id'] : null)
                : $account?->deposit_scheme_id;

            $tenureYears = array_key_exists('tenure_years', $data) && $data['tenure_years'] !== null && $data['tenure_years'] !== ''
                ? max(1, min(3, (int) $data['tenure_years']))
                : $account?->tenure_years;

            if ($depositSchemeId === null && $tenureYears !== null) {
                $depositSchemeId = DepositScheme::where('code', "DD{$tenureYears}Y")->value('id');
            } elseif ($depositSchemeId !== null && $tenureYears === null) {
                $linkedSchemeTenure = DepositScheme::where('id', $depositSchemeId)->value('tenure');
                if ($linkedSchemeTenure !== null) {
                    $tenureYears = max(1, min(3, (int) $linkedSchemeTenure));
                }
            }

            $startDate = array_key_exists('start_date', $data) && ! empty($data['start_date'])
                ? Carbon::parse((string) $data['start_date'])->toDateString()
                : ($account?->start_date?->toDateString() ?? ($tenureYears !== null ? Carbon::today()->toDateString() : null));

            $maturityDate = array_key_exists('maturity_date', $data) && ! empty($data['maturity_date'])
                ? Carbon::parse((string) $data['maturity_date'])->toDateString()
                : ($startDate !== null && $tenureYears !== null
                    ? Carbon::parse($startDate)->addYearsNoOverflow($tenureYears)->toDateString()
                    : $account?->maturity_date?->toDateString());

            $interestRate = array_key_exists('interest_rate', $data) && $data['interest_rate'] !== null && $data['interest_rate'] !== ''
                ? round(max(0.00, min(100.00, (float) $data['interest_rate'])), 2)
                : ($account
                    ? (float) $account->interest_rate
                    : ($tenureYears !== null ? (float) PigmiCustomerAccount::standardRateForTenureYears($tenureYears) : $this->getDefaultInterestRate()));

            $payload = [
                'assigned_agent_id' => $assignedAgentId,
                'branch_id' => $customer->branch_id,
                'deposit_id' => $depositId,
                'deposit_scheme_id' => $depositSchemeId,
                'tenure_years' => $tenureYears,
                'start_date' => $startDate,
                'maturity_date' => $maturityDate,
                'target_amount' => $targetAmount,
                'total_verified_deposits' => $verifiedTotal,
                'outstanding_balance' => $outstanding,
                'daily_expected_amount' => array_key_exists('daily_expected_amount', $data)
                    ? ($data['daily_expected_amount'] !== null && $data['daily_expected_amount'] !== '' && (float) $data['daily_expected_amount'] > 0
                        ? (float) $data['daily_expected_amount']
                        : null)
                    : $account?->daily_expected_amount,
                'interest_rate' => $interestRate,
                'status' => $status,
                'assigned_by' => $actor?->id,
                'assigned_at' => $assignedAgentId ? now() : $account?->assigned_at,
                'notes' => array_key_exists('notes', $data) ? trim((string) $data['notes']) : $account?->notes,
            ];

            if ($account) {
                $old = $account->only(['assigned_agent_id', 'target_amount', 'outstanding_balance', 'daily_expected_amount', 'interest_rate', 'status']);
                $account->update($payload);
                $event = 'pigmi_customer_updated';
            } else {
                $old = null;
                $account = PigmiCustomerAccount::create(array_merge($payload, [
                    'customer_id' => $customer->id,
                    'pigmi_account_number' => $this->numberingService->generateNext('pigmi_account'),
                ]));
                $event = 'pigmi_customer_enrolled';
            }

            AuditLog::record(
                event: $event,
                description: "Configured Pigmi account [{$account->pigmi_account_number}] for customer [{$customer->name}] ({$customer->customer_number}). Outstanding: ₹".number_format($outstanding, 2).'.',
                auditable: $account,
                oldValues: $old,
                newValues: $account->only(['assigned_agent_id', 'target_amount', 'total_verified_deposits', 'outstanding_balance', 'daily_expected_amount', 'interest_rate', 'status']),
                amount: $outstanding,
                branchId: $customer->branch_id,
                user: $actor
            );

            return $account->fresh(['customer', 'assignedAgent', 'branch']);
        });
    }

    /**
     * Create a separate Pigmi customer and enroll them into Pigmi Collection (Admin / Branch Staff).
     *
     * @param  array<string, mixed>  $data
     */
    public function createSeparateCustomer(array $data, ?User $actor = null): PigmiCustomerAccount
    {
        $actor = $actor ?? auth()->user();

        return DB::transaction(function () use ($data, $actor): PigmiCustomerAccount {
            $assignedAgentId = ! empty($data['assigned_agent_id']) ? (int) $data['assigned_agent_id'] : null;
            $branchId = ! empty($data['branch_id']) ? (int) $data['branch_id'] : null;

            if ($branchId === null && $assignedAgentId !== null) {
                $branchId = Agent::where('id', $assignedAgentId)->value('branch_id');
            }

            $customer = Customer::create([
                'customer_number' => Customer::generateCustomerNumber(),
                'customer_type' => Customer::TYPE_PIGMI,
                'name' => trim((string) $data['name']),
                'mobile' => trim((string) $data['mobile']),
                'email' => isset($data['email']) && trim((string) $data['email']) !== '' ? trim((string) $data['email']) : null,
                'address' => isset($data['address']) && trim((string) $data['address']) !== '' ? trim((string) $data['address']) : null,
                'pin_code' => isset($data['pin_code']) && trim((string) $data['pin_code']) !== '' ? trim((string) $data['pin_code']) : null,
                'branch_id' => $branchId,
                'agent_id' => $assignedAgentId,
                'status' => Customer::STATUS_ACTIVE,
                'created_by' => $actor?->id,
            ]);

            $targetAmount = array_key_exists('target_amount', $data) && $data['target_amount'] !== null && $data['target_amount'] !== ''
                ? round((float) $data['target_amount'], 2)
                : 0.00;

            return $this->enrollOrUpdateCustomerAccount($customer, [
                'assigned_agent_id' => $assignedAgentId,
                'deposit_scheme_id' => $data['deposit_scheme_id'] ?? null,
                'tenure_years' => $data['tenure_years'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'target_amount' => $targetAmount,
                'daily_expected_amount' => array_key_exists('daily_expected_amount', $data) ? $data['daily_expected_amount'] : null,
                'interest_rate' => array_key_exists('interest_rate', $data) ? $data['interest_rate'] : null,
                'status' => PigmiCustomerAccount::STATUS_ACTIVE,
                'notes' => $data['notes'] ?? null,
            ], $actor);
        });
    }

    /**
     * Create a new customer and enroll them into Pigmi Collection directly from the Agent Mobile App.
     *
     * @param  array<string, mixed>  $data
     */
    public function createCustomerByAgent(Agent $agent, array $data, ?User $actor = null): PigmiCustomerAccount
    {
        $actor = $actor ?? auth()->user() ?? $agent->user;

        if (! $agent->isActive() || ! $agent->isPigmiEnabled()) {
            throw ValidationException::withMessages([
                'agent' => 'Your agent account is not enabled for Pigmi Collection.',
            ]);
        }

        $setting = $agent->pigmiSetting()->first();
        if (! $setting || ! $setting->allowsCustomerRegistration()) {
            throw ValidationException::withMessages([
                'authorization' => 'New customer registration is disabled for your account by Super Admin.',
            ]);
        }

        $mobile = trim((string) ($data['mobile'] ?? ''));
        $email = isset($data['email']) && trim((string) $data['email']) !== '' ? trim((string) $data['email']) : null;

        if ($mobile !== '' && Customer::where('mobile', $mobile)->exists()) {
            throw ValidationException::withMessages([
                'mobile' => 'A customer with this mobile number already exists.',
            ]);
        }

        if ($email !== null && Customer::where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'A customer with this email address already exists.',
            ]);
        }

        $shouldAutoAssign = $setting->allowsAutoAssign()
            && (bool) Setting::get('pigmi.auto_assign_registered_customers', true);

        return DB::transaction(function () use ($agent, $data, $actor, $mobile, $email, $shouldAutoAssign): PigmiCustomerAccount {
            $dobInput = $data['date_of_birth'] ?? $data['dob'] ?? null;
            $dob = is_string($dobInput) && trim($dobInput) !== '' ? trim($dobInput) : null;

            $customer = Customer::create([
                'customer_number' => Customer::generateCustomerNumber(),
                'customer_type' => Customer::TYPE_PIGMI,
                'name' => trim((string) $data['name']),
                'mobile' => $mobile,
                'email' => $email,
                'date_of_birth' => $dob,
                'address' => isset($data['address']) && trim((string) $data['address']) !== '' ? trim((string) $data['address']) : null,
                'pin_code' => isset($data['pin_code']) && trim((string) $data['pin_code']) !== '' ? trim((string) $data['pin_code']) : null,
                'branch_id' => $agent->branch_id,
                'agent_id' => $shouldAutoAssign ? $agent->id : null,
                'status' => Customer::STATUS_ACTIVE,
                'created_by' => $actor?->id,
            ]);

            $this->syncOptionalCustomerKyc($customer, $data);

            $targetAmount = array_key_exists('target_amount', $data) && $data['target_amount'] !== null && $data['target_amount'] !== ''
                ? round((float) $data['target_amount'], 2)
                : 0.00;

            $account = $this->enrollOrUpdateCustomerAccount($customer, [
                'assigned_agent_id' => $shouldAutoAssign ? $agent->id : null,
                'deposit_scheme_id' => $data['deposit_scheme_id'] ?? null,
                'tenure_years' => $data['tenure_years'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'target_amount' => $targetAmount,
                'daily_expected_amount' => array_key_exists('daily_expected_amount', $data) ? $data['daily_expected_amount'] : null,
                'interest_rate' => array_key_exists('interest_rate', $data) ? $data['interest_rate'] : null,
                'status' => PigmiCustomerAccount::STATUS_ACTIVE,
                'notes' => $data['notes'] ?? null,
            ], $actor);

            if ($shouldAutoAssign) {
                CollectionCustomerAssignment::create([
                    'agent_id' => $agent->id,
                    'customer_id' => $customer->id,
                    'account_type' => CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS,
                    'is_active' => true,
                    'assigned_by' => $actor?->id,
                    'assigned_at' => now(),
                    'notes' => 'Auto-assigned on registration',
                ]);

                CollectionAssignmentHistory::create([
                    'customer_id' => $customer->id,
                    'account_type' => 'CUSTOMER',
                    'pigmi_customer_account_id' => $account->id,
                    'previous_agent_id' => null,
                    'new_agent_id' => $agent->id,
                    'action' => CollectionAssignmentHistory::ACTION_AUTO_ASSIGNED,
                    'performed_by' => $actor?->id,
                    'reason' => 'Auto-assigned upon agent registration',
                ]);
            }

            AuditLog::record(
                event: 'pigmi_customer_created_by_agent',
                description: "Agent [{$agent->name}] ({$agent->agent_id}) registered new Pigmi customer [{$customer->name}] ({$customer->customer_number} / {$account->pigmi_account_number}).",
                auditable: $customer,
                newValues: [
                    'customer_number' => $customer->customer_number,
                    'pigmi_account_number' => $account->pigmi_account_number,
                    'name' => $customer->name,
                    'mobile' => $customer->mobile,
                    'daily_expected_amount' => $account->daily_expected_amount,
                    'target_amount' => $account->target_amount,
                ],
                branchId: $customer->branch_id,
                user: $actor
            );

            return $account;
        });
    }

    /**
     * Update an assigned Pigmi customer's details and daily collection configuration from the Agent App.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateCustomerByAgent(Agent $agent, PigmiCustomerAccount $account, array $data, ?User $actor = null): PigmiCustomerAccount
    {
        $actor = $actor ?? auth()->user() ?? $agent->user;

        if (! app(CollectionAssignmentService::class)->isAgentAuthorizedForPigmiAccount($agent, $account)) {
            throw ValidationException::withMessages([
                'customer_id' => 'This customer is not assigned to you for Pigmi Collection.',
            ]);
        }

        return DB::transaction(function () use ($agent, $account, $data, $actor): PigmiCustomerAccount {
            $customer = Customer::where('id', $account->customer_id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('mobile', $data)) {
                $newMobile = trim((string) $data['mobile']);
                if ($newMobile !== '' && Customer::where('mobile', $newMobile)->where('id', '!=', $customer->id)->exists()) {
                    throw ValidationException::withMessages([
                        'mobile' => 'A customer with this mobile number already exists.',
                    ]);
                }
            }

            if (array_key_exists('email', $data)) {
                $newEmail = $data['email'] !== null ? trim((string) $data['email']) : '';
                if ($newEmail !== '' && Customer::where('email', $newEmail)->where('id', '!=', $customer->id)->exists()) {
                    throw ValidationException::withMessages([
                        'email' => 'A customer with this email address already exists.',
                    ]);
                }
            }

            $oldValues = [
                'name' => $customer->name,
                'mobile' => $customer->mobile,
                'email' => $customer->email,
                'date_of_birth' => $customer->date_of_birth?->toDateString(),
                'address' => $customer->address,
                'pin_code' => $customer->pin_code,
                'daily_expected_amount' => $account->daily_expected_amount,
                'target_amount' => $account->target_amount,
            ];

            $customerUpdates = [];
            foreach (['name', 'mobile', 'email', 'address', 'pin_code'] as $field) {
                if (array_key_exists($field, $data)) {
                    $val = $data[$field] !== null ? trim((string) $data[$field]) : null;
                    $customerUpdates[$field] = $val === '' ? null : $val;
                }
            }
            if (array_key_exists('date_of_birth', $data) || array_key_exists('dob', $data)) {
                $dobInput = $data['date_of_birth'] ?? $data['dob'] ?? null;
                $dob = is_string($dobInput) && trim($dobInput) !== '' ? trim($dobInput) : null;
                $customerUpdates['date_of_birth'] = $dob;
            }
            if (! empty($customerUpdates)) {
                $customer->update($customerUpdates);
            }

            $this->syncOptionalCustomerKyc($customer, $data);

            $accountData = [];
            if (array_key_exists('daily_expected_amount', $data)) {
                $accountData['daily_expected_amount'] = $data['daily_expected_amount'];
            }
            if (array_key_exists('deposit_scheme_id', $data)) {
                $accountData['deposit_scheme_id'] = $data['deposit_scheme_id'];
            }
            if (array_key_exists('tenure_years', $data)) {
                $accountData['tenure_years'] = $data['tenure_years'];
            }
            if (array_key_exists('start_date', $data) && ! empty($data['start_date'])) {
                $accountData['start_date'] = $data['start_date'];
            }
            if (array_key_exists('interest_rate', $data) && $data['interest_rate'] !== null && $data['interest_rate'] !== '') {
                $accountData['interest_rate'] = $data['interest_rate'];
            }
            if (array_key_exists('target_amount', $data) && $data['target_amount'] !== null && $data['target_amount'] !== '') {
                $accountData['target_amount'] = (float) $data['target_amount'];
            }
            if (array_key_exists('notes', $data)) {
                $accountData['notes'] = $data['notes'];
            }
            if (array_key_exists('status', $data) && ! empty($data['status'])) {
                $accountData['status'] = $data['status'];
            }

            $updatedAccount = ! empty($accountData)
                ? $this->enrollOrUpdateCustomerAccount($customer->fresh(), $accountData, $actor)
                : $account->fresh(['customer', 'assignedAgent', 'branch']);

            AuditLog::record(
                event: 'pigmi_customer_updated_by_agent',
                description: "Agent [{$agent->name}] updated Pigmi customer [{$customer->name}] ({$customer->customer_number}).",
                auditable: $customer,
                oldValues: $oldValues,
                newValues: [
                    'name' => $customer->name,
                    'mobile' => $customer->mobile,
                    'email' => $customer->email,
                    'address' => $customer->address,
                    'pin_code' => $customer->pin_code,
                    'daily_expected_amount' => $updatedAccount->daily_expected_amount,
                    'target_amount' => $updatedAccount->target_amount,
                ],
                branchId: $customer->branch_id,
                user: $actor
            );

            return $updatedAccount;
        });
    }

    /**
     * Persist optional KYC ID document metadata and photo when supplied from agent forms.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncOptionalCustomerKyc(Customer $customer, array $data): void
    {
        $hasIdMeta = array_key_exists('id_number', $data) || array_key_exists('id_type', $data);
        $idPhotoFile = $data['id_photo_file'] ?? null;
        $hasIdPhoto = $idPhotoFile instanceof UploadedFile;

        if (! $hasIdMeta && ! $hasIdPhoto) {
            return;
        }

        $idNumber = strtoupper(trim((string) ($data['id_number'] ?? '')));
        $idType = strtoupper(trim((string) ($data['id_type'] ?? '')));

        $existingKyc = CustomerKyc::where('customer_id', $customer->id)->first();
        $resolvedIdNumber = $idNumber !== '' ? $idNumber : ($existingKyc?->id_number ?? '');

        if ($resolvedIdNumber === '' && ! $hasIdPhoto) {
            return;
        }

        $resolvedIdType = $idType !== '' ? $idType : ($existingKyc?->id_type ?: 'OTHER');
        $sanitizedExpiry = NomineeKycSanitizer::sanitizeIdExpiryDate(
            $resolvedIdType,
            $data['id_expiry_date'] ?? $existingKyc?->getRawOriginal('id_expiry_date')
        );

        $kycPayload = [
            'id_type' => $resolvedIdType,
            'id_number' => $resolvedIdNumber,
            'id_expiry_date' => $sanitizedExpiry?->toDateString(),
            'status' => $existingKyc?->status ?: CustomerKyc::STATUS_PENDING,
            'submitted_at' => $existingKyc?->submitted_at ?: now(),
        ];

        if ($hasIdPhoto) {
            $storedPath = Storage::disk('public')->putFile('customer_kyc', $idPhotoFile);
            if ($storedPath) {
                if (! empty($existingKyc?->id_document_path) && Storage::disk('public')->exists($existingKyc->id_document_path)) {
                    Storage::disk('public')->delete($existingKyc->id_document_path);
                }
                $kycPayload['id_document_path'] = $storedPath;
            }
        }

        CustomerKyc::updateOrCreate(
            ['customer_id' => $customer->id],
            $kycPayload
        );
    }

    /**
     * Get the configured default annual interest rate (% p.a.) for Pigmi accounts.
     */
    public function getDefaultInterestRate(): float
    {
        return round((float) Setting::get('pigmi.default_interest_rate', '0.00'), 2);
    }

    /**
     * Update the default annual interest rate (% p.a.) for Pigmi accounts and optionally apply it to active accounts.
     *
     * @return array{rate: float, updated_accounts: int}
     */
    public function updateDefaultInterestRate(float $rate, bool $applyToActive = false, ?User $actor = null): array
    {
        $actor = $actor ?? auth()->user();
        $normalizedRate = round(max(0.00, min(100.00, $rate)), 2);

        return DB::transaction(function () use ($normalizedRate, $applyToActive, $actor): array {
            $oldRate = $this->getDefaultInterestRate();

            Setting::set(
                'pigmi.default_interest_rate',
                number_format($normalizedRate, 2, '.', ''),
                'string',
                'pigmi',
                'Default annual interest rate (% p.a.) for Pigmi Collection accounts'
            );

            $updatedAccounts = 0;
            if ($applyToActive) {
                $updatedAccounts = PigmiCustomerAccount::where('status', PigmiCustomerAccount::STATUS_ACTIVE)
                    ->update(['interest_rate' => $normalizedRate]);
            }

            AuditLog::record(
                event: 'pigmi_default_interest_rate_updated',
                description: "Updated default Pigmi interest rate from {$oldRate}% to {$normalizedRate}% p.a.".($applyToActive ? " (applied to {$updatedAccounts} active accounts)." : '.'),
                oldValues: ['default_interest_rate' => $oldRate],
                newValues: [
                    'default_interest_rate' => $normalizedRate,
                    'applied_to_active' => $applyToActive,
                    'updated_accounts' => $updatedAccounts,
                ],
                user: $actor
            );

            return [
                'rate' => $normalizedRate,
                'updated_accounts' => $updatedAccounts,
            ];
        });
    }

    /**
     * Update a single Pigmi customer account's annual interest rate (% p.a.).
     */
    public function updateCustomerInterestRate(PigmiCustomerAccount $account, float $rate, ?User $actor = null): PigmiCustomerAccount
    {
        $actor = $actor ?? auth()->user();
        $normalizedRate = round(max(0.00, min(100.00, $rate)), 2);

        return DB::transaction(function () use ($account, $normalizedRate, $actor): PigmiCustomerAccount {
            $locked = PigmiCustomerAccount::with('customer')->where('id', $account->id)->lockForUpdate()->firstOrFail();
            $oldRate = (float) ($locked->interest_rate ?? 0);

            $locked->update(['interest_rate' => $normalizedRate]);

            AuditLog::record(
                event: 'pigmi_customer_interest_rate_updated',
                description: "Updated Pigmi interest rate for [{$locked->pigmi_account_number}] ({$locked->customer?->name}) from {$oldRate}% to {$normalizedRate}% p.a.",
                auditable: $locked,
                oldValues: ['interest_rate' => $oldRate],
                newValues: ['interest_rate' => $normalizedRate],
                branchId: $locked->branch_id,
                user: $actor
            );

            return $locked->fresh(['customer', 'assignedAgent', 'branch']);
        });
    }

    /**
     * Normalize an optional decimal collection limit (null/blank means unlimited).
     *
     * @param  array<string, mixed>  $limits
     */
    private function normalizeLimitFloat(array $limits, string $key, ?float $fallback = null): ?float
    {
        if (! array_key_exists($key, $limits)) {
            return $fallback;
        }

        $value = $limits[$key];
        if ($value === null || $value === '' || (float) $value <= 0) {
            return null;
        }

        return round((float) $value, 2);
    }

    /**
     * Normalize an optional integer collection limit (null/blank/0 means unlimited).
     *
     * @param  array<string, mixed>  $limits
     */
    private function normalizeLimitInt(array $limits, string $key, ?int $fallback = null): ?int
    {
        if (! array_key_exists($key, $limits)) {
            return $fallback;
        }

        $value = $limits[$key];
        if ($value === null || $value === '' || (int) $value <= 0) {
            return null;
        }

        return (int) $value;
    }

    /**
     * Compute real-time agent limit utilization & remaining quotas.
     *
     * @return array<string, mixed>
     */
    public function getAgentLimitUsage(Agent $agent, ?string $forDate = null): array
    {
        $setting = $agent->pigmiSetting()->first();
        $date = $forDate ? Carbon::parse($forDate) : Carbon::today();
        $dateString = $date->toDateString();
        $monthStart = $date->copy()->startOfMonth()->toDateString();
        $monthEnd = $date->copy()->endOfMonth()->toDateString();

        $perTxnLimit = $setting?->per_transaction_limit !== null ? (float) $setting->per_transaction_limit : null;
        $dailyLimit = $setting?->daily_collection_limit !== null ? (float) $setting->daily_collection_limit : null;
        $monthlyLimit = $setting?->monthly_collection_limit !== null ? (float) $setting->monthly_collection_limit : null;
        $dailyTxnLimit = $setting?->daily_transaction_limit !== null ? (int) $setting->daily_transaction_limit : null;

        $todayStats = PigmiCollection::where('agent_id', $agent->id)
            ->whereDate('collection_date', $dateString)
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as total_count')
            ->first();

        $todayDepositStats = DepositCollectionSubmission::where('agent_id', $agent->id)
            ->whereDate('collection_date', $dateString)
            ->whereNotIn('status', [DepositCollectionSubmission::STATUS_REJECTED, DepositCollectionSubmission::STATUS_REVERSED])
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as total_count')
            ->first();

        $todayVerified = (float) PigmiCollection::where('agent_id', $agent->id)
            ->whereDate('collection_date', $dateString)
            ->where('status', PigmiCollection::STATUS_VERIFIED)
            ->sum('amount')
            + (float) DepositCollectionSubmission::where('agent_id', $agent->id)
                ->whereDate('collection_date', $dateString)
                ->where('status', DepositCollectionSubmission::STATUS_VERIFIED)
                ->sum('amount');

        $todayPending = (float) PigmiCollection::where('agent_id', $agent->id)
            ->whereDate('collection_date', $dateString)
            ->where('status', PigmiCollection::STATUS_PENDING)
            ->sum('amount')
            + (float) DepositCollectionSubmission::where('agent_id', $agent->id)
                ->whereDate('collection_date', $dateString)
                ->where('status', DepositCollectionSubmission::STATUS_PENDING)
                ->sum('amount');

        $monthUsedAmount = (float) PigmiCollection::where('agent_id', $agent->id)
            ->whereBetween('collection_date', [$monthStart, $monthEnd])
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->sum('amount')
            + (float) DepositCollectionSubmission::where('agent_id', $agent->id)
                ->whereBetween('collection_date', [$monthStart, $monthEnd])
                ->whereNotIn('status', [DepositCollectionSubmission::STATUS_REJECTED, DepositCollectionSubmission::STATUS_REVERSED])
                ->sum('amount');

        $monthVerifiedAmount = (float) PigmiCollection::where('agent_id', $agent->id)
            ->whereBetween('collection_date', [$monthStart, $monthEnd])
            ->where('status', PigmiCollection::STATUS_VERIFIED)
            ->sum('amount')
            + (float) DepositCollectionSubmission::where('agent_id', $agent->id)
                ->whereBetween('collection_date', [$monthStart, $monthEnd])
                ->where('status', DepositCollectionSubmission::STATUS_VERIFIED)
                ->sum('amount');

        $todayUsedAmount = (float) ($todayStats?->total_amount ?? 0) + (float) ($todayDepositStats?->total_amount ?? 0);
        $todayUsedCount = (int) ($todayStats?->total_count ?? 0) + (int) ($todayDepositStats?->total_count ?? 0);

        $remainingDaily = $dailyLimit !== null ? max(0.00, round($dailyLimit - $todayUsedAmount, 2)) : null;
        $remainingMonthly = $monthlyLimit !== null ? max(0.00, round($monthlyLimit - $monthUsedAmount, 2)) : null;
        $remainingDailyTxns = $dailyTxnLimit !== null ? max(0, $dailyTxnLimit - $todayUsedCount) : null;

        $caps = array_values(array_filter([$perTxnLimit, $remainingDaily, $remainingMonthly], fn (?float $v): bool => $v !== null));

        return [
            'is_pigmi_enabled' => (bool) ($setting?->is_pigmi_enabled ?? false),
            'is_pigmi_only' => (bool) ($setting?->is_pigmi_only ?? false),
            'allow_cash' => $setting?->allowsCash() ?? true,
            'allow_upi' => $setting?->allowsUpi() ?? true,
            'allow_new_customer_registration' => $setting?->allowsCustomerRegistration() ?? true,
            'auto_assign_registered_customers' => $setting?->allowsAutoAssign() ?? true,
            'pigmi_daily_enabled' => $setting?->allowsPigmiDaily() ?? true,
            'allow_all_schemes' => $setting?->allowsAllSchemes() ?? true,
            'per_transaction_limit' => $perTxnLimit,
            'daily_collection_limit' => $dailyLimit,
            'monthly_collection_limit' => $monthlyLimit,
            'daily_transaction_limit' => $dailyTxnLimit,
            'today_used_amount' => round($todayUsedAmount, 2),
            'today_verified_amount' => round($todayVerified, 2),
            'today_pending_amount' => round($todayPending, 2),
            'today_used_count' => $todayUsedCount,
            'month_used_amount' => round($monthUsedAmount, 2),
            'month_verified_amount' => round($monthVerifiedAmount, 2),
            'remaining_daily_amount' => $remainingDaily,
            'remaining_monthly_amount' => $remainingMonthly,
            'remaining_daily_transactions' => $remainingDailyTxns,
            'effective_max_collectable_now' => $caps !== [] ? max(0.00, min($caps)) : null,
        ];
    }

    /**
     * Enforce unified agent limits inside an active DB transaction using row-level locks
     * across both Pigmi collections and Deposit scheme submissions (excluding REJECTED/REVERSED).
     */
    public function enforceAgentLimitsLocked(
        PigmiAgentSetting $setting,
        int $agentId,
        float $amount,
        string $collectionDate
    ): void {
        if ($setting->per_transaction_limit !== null) {
            $perTxnLimit = (float) $setting->per_transaction_limit;
            if ($amount > $perTxnLimit) {
                throw ValidationException::withMessages([
                    'amount' => 'Amount ₹'.number_format($amount, 2).' exceeds your per-transaction limit of ₹'.number_format($perTxnLimit, 2).'.',
                ]);
            }
        }

        $dateCarbon = Carbon::parse($collectionDate);
        $dateString = $dateCarbon->toDateString();

        $appTz = (string) config('app.timezone', 'UTC');
        $nowIst = Carbon::now(UpiPaymentValidationService::TIMEZONE);
        $todayIstString = $nowIst->toDateString();
        $todayUtcStart = $nowIst->copy()->startOfDay()->setTimezone($appTz)->toDateTimeString();
        $todayUtcEnd = $nowIst->copy()->endOfDay()->setTimezone($appTz)->toDateTimeString();

        $pigmiForDate = PigmiCollection::where('agent_id', $agentId)
            ->whereDate('collection_date', $dateString)
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->lockForUpdate()
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as total_count')
            ->first();

        $depositForDate = DepositCollectionSubmission::where('agent_id', $agentId)
            ->whereDate('collection_date', $dateString)
            ->whereNotIn('status', [DepositCollectionSubmission::STATUS_REJECTED, DepositCollectionSubmission::STATUS_REVERSED])
            ->lockForUpdate()
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as total_count')
            ->first();

        $pigmiTodayCreated = PigmiCollection::where('agent_id', $agentId)
            ->whereBetween('created_at', [$todayUtcStart, $todayUtcEnd])
            ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
            ->lockForUpdate()
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as total_count')
            ->first();

        $depositTodayCreated = DepositCollectionSubmission::where('agent_id', $agentId)
            ->whereBetween('created_at', [$todayUtcStart, $todayUtcEnd])
            ->whereNotIn('status', [DepositCollectionSubmission::STATUS_REJECTED, DepositCollectionSubmission::STATUS_REVERSED])
            ->lockForUpdate()
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as total_count')
            ->first();

        $dateAmount = (float) ($pigmiForDate?->total_amount ?? 0) + (float) ($depositForDate?->total_amount ?? 0);
        $dateCount = (int) ($pigmiForDate?->total_count ?? 0) + (int) ($depositForDate?->total_count ?? 0);
        $todayCreatedAmount = (float) ($pigmiTodayCreated?->total_amount ?? 0) + (float) ($depositTodayCreated?->total_amount ?? 0);
        $todayCreatedCount = (int) ($pigmiTodayCreated?->total_count ?? 0) + (int) ($depositTodayCreated?->total_count ?? 0);

        if ($setting->daily_transaction_limit !== null) {
            $dailyTxnLimit = (int) $setting->daily_transaction_limit;
            if (($dateCount + 1) > $dailyTxnLimit) {
                throw ValidationException::withMessages([
                    'amount' => "Daily transaction count limit ({$dailyTxnLimit}) reached for {$dateString}.",
                ]);
            }
            if (($todayCreatedCount + 1) > $dailyTxnLimit) {
                throw ValidationException::withMessages([
                    'amount' => "Daily transaction count limit ({$dailyTxnLimit}) reached for today ({$todayIstString}).",
                ]);
            }
        }

        if ($setting->daily_collection_limit !== null) {
            $dailyLimit = (float) $setting->daily_collection_limit;
            if (($dateAmount + $amount) > $dailyLimit) {
                $remainingDaily = max(0.00, round($dailyLimit - $dateAmount, 2));
                throw ValidationException::withMessages([
                    'amount' => 'Amount exceeds your remaining daily collection limit (₹'.number_format($remainingDaily, 2).' remaining out of ₹'.number_format($dailyLimit, 2).').',
                ]);
            }
            if (($todayCreatedAmount + $amount) > $dailyLimit) {
                $remainingToday = max(0.00, round($dailyLimit - $todayCreatedAmount, 2));
                throw ValidationException::withMessages([
                    'amount' => "Amount exceeds today's ({$todayIstString}) remaining daily collection limit (₹".number_format($remainingToday, 2).' remaining out of ₹'.number_format($dailyLimit, 2).').',
                ]);
            }
        }

        if ($setting->monthly_collection_limit !== null) {
            $monthStart = $dateCarbon->copy()->startOfMonth()->toDateString();
            $monthEnd = $dateCarbon->copy()->endOfMonth()->toDateString();

            $monthAmount = (float) PigmiCollection::where('agent_id', $agentId)
                ->whereBetween('collection_date', [$monthStart, $monthEnd])
                ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
                ->lockForUpdate()
                ->sum('amount')
                + (float) DepositCollectionSubmission::where('agent_id', $agentId)
                    ->whereBetween('collection_date', [$monthStart, $monthEnd])
                    ->whereNotIn('status', [DepositCollectionSubmission::STATUS_REJECTED, DepositCollectionSubmission::STATUS_REVERSED])
                    ->lockForUpdate()
                    ->sum('amount');

            $currentMonthUtcStart = $nowIst->copy()->startOfMonth()->startOfDay()->setTimezone($appTz)->toDateTimeString();
            $currentMonthUtcEnd = $nowIst->copy()->endOfMonth()->endOfDay()->setTimezone($appTz)->toDateTimeString();

            $currentMonthCreatedAmount = (float) PigmiCollection::where('agent_id', $agentId)
                ->whereBetween('created_at', [$currentMonthUtcStart, $currentMonthUtcEnd])
                ->whereNotIn('status', [PigmiCollection::STATUS_REJECTED, PigmiCollection::STATUS_REVERSED])
                ->lockForUpdate()
                ->sum('amount')
                + (float) DepositCollectionSubmission::where('agent_id', $agentId)
                    ->whereBetween('created_at', [$currentMonthUtcStart, $currentMonthUtcEnd])
                    ->whereNotIn('status', [DepositCollectionSubmission::STATUS_REJECTED, DepositCollectionSubmission::STATUS_REVERSED])
                    ->lockForUpdate()
                    ->sum('amount');

            $monthlyLimit = (float) $setting->monthly_collection_limit;
            if (($monthAmount + $amount) > $monthlyLimit) {
                $remainingMonthly = max(0.00, round($monthlyLimit - $monthAmount, 2));
                throw ValidationException::withMessages([
                    'amount' => 'Amount exceeds your remaining monthly collection limit (₹'.number_format($remainingMonthly, 2).' remaining out of ₹'.number_format($monthlyLimit, 2).').',
                ]);
            }
            if (($currentMonthCreatedAmount + $amount) > $monthlyLimit) {
                $remainingCurrentMonth = max(0.00, round($monthlyLimit - $currentMonthCreatedAmount, 2));
                throw ValidationException::withMessages([
                    'amount' => 'Amount exceeds your remaining current-month collection limit (₹'.number_format($remainingCurrentMonth, 2).' remaining out of ₹'.number_format($monthlyLimit, 2).').',
                ]);
            }
        }
    }

    /**
     * Submit a new Pigmi collection payment for Admin verification.
     * Uses pessimistic row locking to enforce limits and prevent duplicate UTRs under concurrency.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitCollection(
        Agent $agent,
        array $data,
        ?UploadedFile $screenshot = null,
        ?User $actor = null
    ): PigmiCollection {
        $actor = $actor ?? auth()->user();
        $upiValidation = $this->upiValidation ?? app(UpiPaymentValidationService::class);

        $paymentMethod = PigmiCollection::normalizePaymentMethod($data['payment_method'] ?? null);
        $isCash = $paymentMethod === PigmiCollection::PAYMENT_METHOD_CASH;

        if (! $isCash && ! (bool) Setting::get('pigmi.qr_enabled', true)) {
            throw ValidationException::withMessages([
                'qr' => 'Bank UPI QR payments are currently disabled by Super Admin.',
            ]);
        }

        if (! $agent->isActive()) {
            throw ValidationException::withMessages([
                'agent' => 'Your agent account is not active.',
            ]);
        }

        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Collection amount must be greater than zero.',
            ]);
        }

        $isOcrCapture = ! empty($data['ocr_capture_used']);

        if ($isCash) {
            $utr = strtoupper(trim((string) ($data['utr_number'] ?? '')));
            if ($utr === '') {
                $utr = 'CSH-'.Carbon::now(UpiPaymentValidationService::TIMEZONE)->format('YmdHis').'-'.Str::upper(Str::random(4));
            }
            $txMeta = [
                'transaction_date' => null,
                'transaction_time' => null,
                'transaction_at' => null,
            ];
            $ocrMeta = [
                'ocr_capture_used' => false,
                'ocr_raw_utr' => null,
                'ocr_raw_date' => null,
                'ocr_raw_time' => null,
                'ocr_corrected' => false,
                'ocr_correction_fields' => [],
                'ocr_warnings' => [],
            ];
        } else {
            $utr = $upiValidation->resolveOptionalUpiUtr($data['utr_number'] ?? null);

            $txMeta = $upiValidation->validateTransactionDateTime(
                $data['transaction_date'] ?? null,
                $data['transaction_time'] ?? null,
                false
            );
            $ocrMeta = $upiValidation->extractOcrAuditMetadata(
                $data,
                $utr,
                $txMeta['transaction_date'],
                $txMeta['transaction_time']
            );
        }

        $allowAdvance = ! empty($data['allow_advance']);
        $collectionDate = $upiValidation->validateCollectionDate($data['collection_date'] ?? null);

        $idempotencyKey = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;
        if ($idempotencyKey === '') {
            $idempotencyKey = null;
        }

        if ($idempotencyKey !== null) {
            $existing = PigmiCollection::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ((int) $existing->agent_id !== (int) $agent->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Idempotency key belongs to another agent.',
                    ]);
                }

                return $existing;
            }
        }

        $screenshotPath = $screenshot !== null
            ? $upiValidation->storeEvidencePhoto($screenshot, 'pigmi-ss')
            : null;

        $qrConfig = $isCash ? ['upi_id' => null, 'bank_name' => null] : $this->qrService->getBankQrConfig();
        $utrLockAcquired = false;
        $committed = false;
        $returnedExisting = false;

        try {
            if (! $isCash) {
                $utrLockAcquired = $upiValidation->acquireUtrLock($utr);
            }

            $collection = DB::transaction(function () use (
                $agent,
                $data,
                $amount,
                $paymentMethod,
                $isCash,
                $allowAdvance,
                $utr,
                $collectionDate,
                $txMeta,
                $ocrMeta,
                $screenshotPath,
                $qrConfig,
                $idempotencyKey,
                $actor,
                $upiValidation,
                &$returnedExisting
            ): PigmiCollection {
                // 1. Lock agent Pigmi settings row to serialize concurrent submissions by this agent
                $setting = PigmiAgentSetting::where('agent_id', $agent->id)->lockForUpdate()->first();
                if (! $setting || ! $setting->is_pigmi_enabled) {
                    throw ValidationException::withMessages([
                        'agent' => 'Pigmi Collection permission is not enabled for your account. Contact Super Admin.',
                    ]);
                }

                if ($idempotencyKey !== null) {
                    $existing = PigmiCollection::where('idempotency_key', $idempotencyKey)->first();
                    if ($existing) {
                        if ((int) $existing->agent_id !== (int) $agent->id) {
                            throw ValidationException::withMessages([
                                'idempotency_key' => 'Idempotency key belongs to another agent.',
                            ]);
                        }
                        $returnedExisting = true;

                        return $existing;
                    }
                }

                if (! $setting->allowsPigmiDaily()) {
                    throw ValidationException::withMessages([
                        'agent' => 'Daily Pigmi Collection is disabled for your account by Super Admin.',
                    ]);
                }

                if ($isCash && ! $setting->allowsCash()) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'Cash collection permission is disabled for your account by Super Admin.',
                    ]);
                }

                if (! $isCash && ! $setting->allowsUpi()) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'UPI collection permission is disabled for your account by Super Admin.',
                    ]);
                }

                // 2. Lock Pigmi customer account row
                $accountQuery = PigmiCustomerAccount::query()->lockForUpdate();
                if (! empty($data['pigmi_customer_account_id'])) {
                    $account = $accountQuery->where('id', (int) $data['pigmi_customer_account_id'])->first();
                } elseif (! empty($data['customer_id'])) {
                    $account = $accountQuery->where('customer_id', (int) $data['customer_id'])->first();
                } else {
                    $account = null;
                }

                if (! $account) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'Pigmi customer account not found.',
                    ]);
                }

                if (! app(CollectionAssignmentService::class)->isAgentAuthorizedForPigmiAccount($agent, $account)) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'This customer is not assigned to you for Pigmi Collection.',
                    ]);
                }

                $customer = Customer::find($account->customer_id);
                if (! $customer || ! $customer->isActive() || ! $account->isActive()) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'Customer or Pigmi account is not active for collections.',
                    ]);
                }

                // 3. Validate against Customer Outstanding Balance (accounting for pending submissions)
                $hasFixedTarget = (float) $account->target_amount > 0;
                if ($hasFixedTarget && ! $allowAdvance) {
                    $pendingForAccount = (float) PigmiCollection::where('pigmi_customer_account_id', $account->id)
                        ->where('status', PigmiCollection::STATUS_PENDING)
                        ->lockForUpdate()
                        ->sum('amount');

                    $availableCustomerBalance = max(0.00, round((float) $account->outstanding_balance - $pendingForAccount, 2));
                    if ($amount > $availableCustomerBalance) {
                        throw ValidationException::withMessages([
                            'amount' => 'Amount ₹'.number_format($amount, 2).' exceeds available customer outstanding balance (₹'.number_format($availableCustomerBalance, 2).($pendingForAccount > 0 ? ', excluding ₹'.number_format($pendingForAccount, 2).' pending verification' : '').').',
                        ]);
                    }
                }

                // 4-6. Enforce unified per-transaction, daily count, daily amount, and monthly limits across Pigmi & Deposits
                $this->enforceAgentLimitsLocked($setting, (int) $agent->id, $amount, $collectionDate);

                // 7. Prevent Duplicate UTR Numbers (for UPI payments) across all collection modules
                if (! $isCash) {
                    $upiValidation->assertUniqueUtrAcrossModules($utr);
                }

                $collection = null;
                for ($attempt = 0; $attempt < 5; $attempt++) {
                    $collectionNumber = $this->numberingService->generateNext('pigmi_collection');
                    try {
                        $collection = DB::transaction(fn () => PigmiCollection::create([
                            'collection_number' => $collectionNumber,
                            'pigmi_customer_account_id' => $account->id,
                            'customer_id' => $customer->id,
                            'agent_id' => $agent->id,
                            'branch_id' => $account->branch_id ?? $customer->branch_id ?? $agent->branch_id,
                            'amount' => $amount,
                            'collection_date' => $collectionDate,
                            'transaction_date' => $txMeta['transaction_date'],
                            'transaction_time' => $txMeta['transaction_time'],
                            'transaction_at' => $txMeta['transaction_at'],
                            'payment_method' => $paymentMethod,
                            'utr_number' => $utr,
                            'active_utr_key' => $isCash ? null : $utr,
                            'screenshot_path' => $screenshotPath,
                            'ocr_capture_used' => $ocrMeta['ocr_capture_used'],
                            'ocr_raw_utr' => $ocrMeta['ocr_raw_utr'],
                            'ocr_raw_date' => $ocrMeta['ocr_raw_date'],
                            'ocr_raw_time' => $ocrMeta['ocr_raw_time'],
                            'ocr_corrected' => $ocrMeta['ocr_corrected'],
                            'ocr_correction_fields' => $ocrMeta['ocr_correction_fields'],
                            'ocr_warnings' => $ocrMeta['ocr_warnings'],
                            'qr_upi_id' => $qrConfig['upi_id'] ?: null,
                            'qr_bank_name' => $qrConfig['bank_name'] ?: null,
                            'status' => PigmiCollection::STATUS_PENDING,
                            'remarks' => isset($data['remarks']) && trim((string) $data['remarks']) !== '' ? trim((string) $data['remarks']) : null,
                            'idempotency_key' => $idempotencyKey,
                            'created_by' => $actor?->id,
                        ]));
                        break;
                    } catch (QueryException $e) {
                        if ($this->isUniqueViolationFor($e, ['collection_number']) && $attempt < 4) {
                            continue;
                        }
                        throw $e;
                    }
                }

                AuditLog::record(
                    event: 'pigmi_collection_submitted',
                    description: "Agent [{$agent->name}] submitted {$paymentMethod} Pigmi collection [{$collection->collection_number}] for customer [{$customer->name}] of ₹".number_format($amount, 2)." (Ref: {$utr}). Status: PENDING.",
                    auditable: $collection,
                    newValues: $collection->only([
                        'collection_number', 'customer_id', 'agent_id', 'amount', 'payment_method', 'utr_number',
                        'collection_date', 'transaction_date', 'transaction_time', 'ocr_capture_used', 'ocr_corrected', 'status',
                    ]),
                    amount: $amount,
                    branchId: $collection->branch_id,
                    user: $actor
                );

                if ($ocrMeta['ocr_corrected']) {
                    AuditLog::record(
                        event: 'pigmi_ocr_data_corrected',
                        description: "Agent [{$agent->name}] manually corrected OCR fields (".implode(', ', $ocrMeta['ocr_correction_fields']).") on Pigmi collection [{$collection->collection_number}].",
                        auditable: $collection,
                        oldValues: [
                            'utr_number' => $ocrMeta['ocr_raw_utr'],
                            'transaction_date' => $ocrMeta['ocr_raw_date'],
                            'transaction_time' => $ocrMeta['ocr_raw_time'],
                        ],
                        newValues: [
                            'utr_number' => $utr,
                            'transaction_date' => $txMeta['transaction_date'],
                            'transaction_time' => $txMeta['transaction_time'],
                            'corrected_fields' => $ocrMeta['ocr_correction_fields'],
                        ],
                        amount: $amount,
                        branchId: $collection->branch_id,
                        user: $actor
                    );
                }

                return $collection;
            });

            $committed = true;

            if ($returnedExisting) {
                $upiValidation->deleteEvidencePhoto($screenshotPath);

                return $collection->loadMissing(['customer', 'agent', 'pigmiCustomerAccount', 'branch']);
            }

            $customerEmail = isset($data['customer_email']) && trim((string) $data['customer_email']) !== ''
                ? trim((string) $data['customer_email'])
                : null;
            if ($customerEmail !== null && $collection->customer && empty($collection->customer->email)) {
                $collection->customer->updateQuietly(['email' => $customerEmail]);
            }

            $sendEmail = ! array_key_exists('send_email', $data) || filter_var($data['send_email'], FILTER_VALIDATE_BOOLEAN);

            // Only auto-verify UPI payments when complete, unedited OCR capture proof metadata is present.
            $hasCompleteUpiProof = $isOcrCapture
                && $txMeta['transaction_date'] !== null
                && $txMeta['transaction_time'] !== null
                && preg_match('/^\d{12}$/', $utr) === 1
                && ! $ocrMeta['ocr_corrected']
                && empty($ocrMeta['ocr_warnings']);
            $autoVerify = $isCash
                ? (bool) Setting::get('pigmi.auto_verify_cash', true)
                : ($hasCompleteUpiProof && (bool) Setting::get('pigmi.auto_verify_upi', false));
            $verifier = $actor ?? $agent->user;
            if ($autoVerify && $verifier !== null && $collection->status === PigmiCollection::STATUS_PENDING) {
                $collection = $this->verifyCollection(
                    $collection,
                    $verifier,
                    $isCash ? 'Cash collected and verified at collection time.' : 'Verified by agent at collection time.',
                    true,
                    $allowAdvance,
                    $customerEmail,
                    $sendEmail
                );
            }

            return $collection->loadMissing(['customer', 'agent', 'pigmiCustomerAccount', 'branch']);
        } catch (QueryException $e) {
            if (! $committed) {
                $upiValidation->deleteEvidencePhoto($screenshotPath);
            }
            if ($idempotencyKey !== null && $this->isUniqueViolation($e)) {
                $existing = PigmiCollection::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    if ((int) $existing->agent_id !== (int) $agent->id) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'Idempotency key belongs to another agent.',
                        ]);
                    }

                    return $existing->loadMissing(['customer', 'agent', 'pigmiCustomerAccount', 'branch']);
                }
            }
            if (! $isCash && $this->isUniqueViolationFor($e, ['active_utr_key', 'utr_number'])) {
                throw ValidationException::withMessages([
                    'utr_number' => "Duplicate UTR '{$utr}': this UPI transaction reference has already been submitted.",
                ]);
            }
            throw $e;
        } catch (\Throwable $e) {
            if (! $committed) {
                $upiValidation->deleteEvidencePhoto($screenshotPath);
            }
            throw $e;
        } finally {
            if ($utrLockAcquired) {
                $upiValidation->releaseUtrLock($utr);
            }
        }
    }

    /**
     * Admin verifies a pending Pigmi collection, atomically updating confirmed customer ledger & generating receipt.
     */
    public function verifyCollection(
        PigmiCollection $collection,
        User $actor,
        ?string $remarks = null,
        bool $allowAgentSelfVerify = false,
        bool $allowAdvance = false,
        ?string $invoiceEmail = null,
        bool $sendEmail = true
    ): PigmiCollection {
        if (! $allowAgentSelfVerify && ! ($actor->isAdmin() || $actor->hasPermission('verify-pigmi-payments'))) {
            throw ValidationException::withMessages([
                'authorization' => 'Only authorized administrators can verify Pigmi payments.',
            ]);
        }

        $verified = DB::transaction(function () use ($collection, $actor, $remarks, $allowAdvance): PigmiCollection {
            $lockedCollection = PigmiCollection::where('id', $collection->id)->lockForUpdate()->firstOrFail();

            if (! $lockedCollection->isPending()) {
                throw ValidationException::withMessages([
                    'status' => "Collection '{$lockedCollection->collection_number}' is already '{$lockedCollection->status}' and cannot be verified again.",
                ]);
            }

            if (PigmiCustomerLedger::where('pigmi_collection_id', $lockedCollection->id)->exists()) {
                throw ValidationException::withMessages([
                    'status' => "Duplicate ledger credit prevented for '{$lockedCollection->collection_number}'.",
                ]);
            }

            $lockedAccount = PigmiCustomerAccount::where('id', $lockedCollection->pigmi_customer_account_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAccount->deposit_id && Deposit::whereKey($lockedAccount->deposit_id)->where('status', Deposit::STATUS_CLOSED)->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'The linked deposit is CLOSED, so this collection cannot be verified. Reject it instead.',
                ]);
            }

            $amount = round((float) $lockedCollection->amount, 2);
            $verifiedBefore = round((float) $lockedAccount->total_verified_deposits, 2);
            $outstandingBefore = round((float) $lockedAccount->outstanding_balance, 2);
            $hasFixedTarget = (float) $lockedAccount->target_amount > 0;

            if ($hasFixedTarget && $amount > $outstandingBefore && ! $allowAdvance) {
                throw ValidationException::withMessages([
                    'amount' => 'Cannot verify: payment amount (₹'.number_format($amount, 2).') exceeds current confirmed outstanding balance (₹'.number_format($outstandingBefore, 2).').',
                ]);
            }

            $verifiedAfter = round($verifiedBefore + $amount, 2);
            $targetAmount = (float) $lockedAccount->target_amount;
            if ($hasFixedTarget && $amount > $outstandingBefore && $allowAdvance) {
                $targetAmount = $verifiedAfter;
            }
            $outstandingAfter = $hasFixedTarget ? max(0.00, round($targetAmount - $verifiedAfter, 2)) : 0.00;
            $receiptNumber = $lockedCollection->receipt_number ?: $this->numberingService->generateNext('pigmi_receipt');
            $verifiedAt = now();

            $lockedAccount->update([
                'target_amount' => $targetAmount,
                'total_verified_deposits' => $verifiedAfter,
                'outstanding_balance' => $outstandingAfter,
                'last_collection_date' => $lockedCollection->collection_date,
                'status' => match (true) {
                    $lockedAccount->status === PigmiCustomerAccount::STATUS_INACTIVE => PigmiCustomerAccount::STATUS_INACTIVE,
                    $hasFixedTarget && $outstandingAfter <= 0 && ! $allowAdvance => PigmiCustomerAccount::STATUS_COMPLETED,
                    default => PigmiCustomerAccount::STATUS_ACTIVE,
                },
            ]);

            PigmiCustomerLedger::create([
                'pigmi_customer_account_id' => $lockedAccount->id,
                'pigmi_collection_id' => $lockedCollection->id,
                'customer_id' => $lockedCollection->customer_id,
                'agent_id' => $lockedCollection->agent_id,
                'branch_id' => $lockedCollection->branch_id,
                'entry_type' => PigmiCustomerLedger::ENTRY_CREDIT,
                'amount' => $amount,
                'verified_deposits_before' => $verifiedBefore,
                'verified_deposits_after' => $verifiedAfter,
                'outstanding_before' => $outstandingBefore,
                'outstanding_after' => $outstandingAfter,
                'collection_date' => $lockedCollection->collection_date,
                'payment_method' => $lockedCollection->payment_method,
                'utr_number' => $lockedCollection->utr_number,
                'receipt_number' => $receiptNumber,
                'verified_by' => $actor->id,
                'verified_at' => $verifiedAt,
                'notes' => $remarks ? trim($remarks) : null,
            ]);

            $lockedCollection->update([
                'status' => PigmiCollection::STATUS_VERIFIED,
                'receipt_number' => $receiptNumber,
                'verified_by' => $actor->id,
                'verified_at' => $verifiedAt,
                'verification_remarks' => $remarks ? trim($remarks) : null,
                'ledger_before_balance' => $outstandingBefore,
                'ledger_after_balance' => $outstandingAfter,
            ]);

            if ($lockedAccount->deposit_id) {
                $this->syncVerifiedCollectionToDailyDeposit($lockedCollection, $lockedAccount, $actor, $remarks);
            }

            $balanceSummary = $hasFixedTarget
                ? 'Confirmed customer outstanding balance updated from ₹'.number_format($outstandingBefore, 2).' to ₹'.number_format($outstandingAfter, 2).'.'
                : 'Confirmed customer verified savings updated from ₹'.number_format($verifiedBefore, 2).' to ₹'.number_format($verifiedAfter, 2).'.';

            AuditLog::record(
                event: 'pigmi_collection_verified',
                description: "Verified Pigmi collection [{$lockedCollection->collection_number}] (Receipt: {$receiptNumber}, UTR: {$lockedCollection->utr_number}) for ₹".number_format($amount, 2).'. '.$balanceSummary,
                auditable: $lockedCollection,
                oldValues: ['status' => PigmiCollection::STATUS_PENDING, 'outstanding_balance' => $outstandingBefore],
                newValues: [
                    'status' => PigmiCollection::STATUS_VERIFIED,
                    'receipt_number' => $receiptNumber,
                    'outstanding_balance' => $outstandingAfter,
                    'utr_number' => $lockedCollection->utr_number,
                    'transaction_date' => $lockedCollection->transaction_date?->toDateString(),
                    'transaction_time' => $lockedCollection->transaction_time,
                    'ocr_corrected' => (bool) $lockedCollection->ocr_corrected,
                    'verification_remarks' => $remarks ? trim($remarks) : null,
                ],
                amount: $amount,
                branchId: $lockedCollection->branch_id,
                user: $actor
            );

            return $lockedCollection->fresh(['customer', 'agent', 'pigmiCustomerAccount', 'branch', 'verifier']);
        });

        $verifiedAccount = $verified->pigmiCustomerAccount;
        if ($verifiedAccount && $verifiedAccount->deposit_id) {
            $linkedDeposit = Deposit::with('scheme')->find($verifiedAccount->deposit_id);
            if ($linkedDeposit) {
                try {
                    app(PromotionTargetService::class)->recordContributionForDeposit($linkedDeposit->fresh(), $actor);
                } catch (\Throwable $e) {
                    Log::warning("Promotion contribution sync error on Pigmi verify [{$verified->collection_number}]: {$e->getMessage()}");
                }
            }
        } elseif ($verifiedAccount && $verifiedAccount->deposit_scheme_id) {
            try {
                app(CommissionService::class)->generateForPigmiCollection($verified, $actor);
            } catch (ValidationException $e) {
                Log::info("Pigmi commission skipped for [{$verified->collection_number}]: ".$e->getMessage());
            } catch (\Throwable $e) {
                Log::warning("Pigmi commission generation error [{$verified->collection_number}]: {$e->getMessage()}");
            }
        }

        $this->notifyAgentOutcome($verified, 'verified', $actor);

        $customerEmail = trim((string) ($invoiceEmail ?: ($verified->customer?->email ?? '')));
        if ($sendEmail && $customerEmail !== '') {
            $mailable = new PigmiCollectionInvoiceMail($verified);
            try {
                Mail::to($customerEmail)->send($mailable);
                app(MailDeliveryService::class)->recordLog([
                    'mail_type' => MailDeliveryLog::TYPE_PIGMI_COLLECTION_INVOICE,
                    'trigger_type' => MailDeliveryLog::TRIGGER_AUTO,
                    'recipient_email' => strtolower($customerEmail),
                    'recipient_name' => $verified->customer?->name,
                    'recipient_type' => 'customer',
                    'subject' => (string) ($mailable->envelope()->subject ?? 'Pigmi Collection Receipt'),
                    'mailable_class' => PigmiCollectionInvoiceMail::class,
                    'related_type' => PigmiCollection::class,
                    'related_id' => $verified->id,
                    'status' => MailDeliveryLog::STATUS_SENT,
                    'sent_by' => $actor?->id,
                    'sent_at' => now(),
                ]);
            } catch (\Throwable $e) {
                app(MailDeliveryService::class)->recordLog([
                    'mail_type' => MailDeliveryLog::TYPE_PIGMI_COLLECTION_INVOICE,
                    'trigger_type' => MailDeliveryLog::TRIGGER_AUTO,
                    'recipient_email' => strtolower($customerEmail),
                    'recipient_name' => $verified->customer?->name,
                    'recipient_type' => 'customer',
                    'subject' => (string) ($mailable->envelope()->subject ?? 'Pigmi Collection Receipt'),
                    'mailable_class' => PigmiCollectionInvoiceMail::class,
                    'related_type' => PigmiCollection::class,
                    'related_id' => $verified->id,
                    'status' => MailDeliveryLog::STATUS_FAILED,
                    'error_message' => mb_substr($e->getMessage(), 0, 2000),
                    'sent_by' => $actor?->id,
                    'sent_at' => null,
                ]);
                Log::warning('Failed to send Pigmi collection invoice email.', [
                    'collection_id' => $verified->id,
                    'customer_email' => $customerEmail,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $verified;
    }

    /**
     * Send or resend a Pigmi collection receipt/invoice email to the specified or customer email.
     */
    public function sendCollectionInvoiceEmail(PigmiCollection $collection, ?string $email = null, ?User $actor = null): string
    {
        $collection->loadMissing(['customer', 'agent', 'branch', 'pigmiCustomerAccount', 'verifier']);

        $targetEmail = trim((string) ($email ?: ($collection->customer?->email ?? '')));
        if ($targetEmail === '') {
            throw ValidationException::withMessages([
                'email' => 'Customer email address is required to send the invoice.',
            ]);
        }

        if ($collection->customer && empty($collection->customer->email)) {
            $collection->customer->updateQuietly(['email' => $targetEmail]);
        }

        $mailable = new PigmiCollectionInvoiceMail($collection);
        Mail::to($targetEmail)->send($mailable);

        app(MailDeliveryService::class)->recordLog([
            'mail_type' => MailDeliveryLog::TYPE_PIGMI_COLLECTION_INVOICE,
            'trigger_type' => MailDeliveryLog::TRIGGER_MANUAL,
            'recipient_email' => strtolower($targetEmail),
            'recipient_name' => $collection->customer?->name,
            'recipient_type' => 'customer',
            'subject' => (string) ($mailable->envelope()->subject ?? 'Pigmi Collection Receipt'),
            'mailable_class' => PigmiCollectionInvoiceMail::class,
            'related_type' => PigmiCollection::class,
            'related_id' => $collection->id,
            'status' => MailDeliveryLog::STATUS_SENT,
            'sent_by' => ($actor ?? auth()->user())?->id,
            'sent_at' => now(),
        ]);

        AuditLog::record(
            event: 'pigmi_collection_invoice_emailed',
            description: "Sent Pigmi collection invoice for [{$collection->collection_number}] to {$targetEmail}.",
            auditable: $collection,
            newValues: ['email' => $targetEmail],
            branchId: $collection->branch_id,
            user: $actor ?? auth()->user()
        );

        return $targetEmail;
    }

    /**
     * Admin rejects a pending Pigmi collection with a mandatory reason. Confirmed ledger is untouched.
     */
    public function rejectCollection(PigmiCollection $collection, User $actor, string $reason): PigmiCollection
    {
        if (! ($actor->isAdmin() || $actor->hasPermission('verify-pigmi-payments'))) {
            throw ValidationException::withMessages([
                'authorization' => 'Only authorized administrators can reject Pigmi payments.',
            ]);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'A rejection reason is required.',
            ]);
        }

        $rejected = DB::transaction(function () use ($collection, $actor, $cleanReason): PigmiCollection {
            $lockedCollection = PigmiCollection::where('id', $collection->id)->lockForUpdate()->firstOrFail();

            if (! $lockedCollection->isPending()) {
                throw ValidationException::withMessages([
                    'status' => "Collection '{$lockedCollection->collection_number}' is already '{$lockedCollection->status}' and cannot be rejected.",
                ]);
            }

            $lockedCollection->update([
                'status' => PigmiCollection::STATUS_REJECTED,
                'rejection_reason' => $cleanReason,
                'rejected_by' => $actor->id,
                'rejected_at' => now(),
                'active_utr_key' => null,
            ]);

            AuditLog::record(
                event: 'pigmi_collection_rejected',
                description: "Rejected Pigmi collection [{$lockedCollection->collection_number}] (UTR: {$lockedCollection->utr_number}) for ₹".number_format((float) $lockedCollection->amount, 2).". Reason: {$cleanReason}.",
                auditable: $lockedCollection,
                oldValues: ['status' => PigmiCollection::STATUS_PENDING],
                newValues: ['status' => PigmiCollection::STATUS_REJECTED, 'rejection_reason' => $cleanReason],
                amount: (float) $lockedCollection->amount,
                branchId: $lockedCollection->branch_id,
                user: $actor
            );

            return $lockedCollection->fresh(['customer', 'agent', 'pigmiCustomerAccount', 'branch', 'rejector']);
        });

        $this->notifyAgentOutcome($rejected, 'rejected', $actor);

        return $rejected;
    }

    /**
     * Authorized transaction reversal for a verified Pigmi collection.
     * Creates a compensating REVERSAL ledger entry and restores customer account balances.
     */
    public function reverseCollection(PigmiCollection $collection, User $actor, string $reason): PigmiCollection
    {
        if (! ($actor->isSuperAdmin() || $actor->isAdmin() || $actor->hasPermission('verify-pigmi-payments'))) {
            throw ValidationException::withMessages([
                'authorization' => 'Only authorized administrators can reverse verified collections.',
            ]);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reversal_reason' => 'A reversal reason is required.',
            ]);
        }

        return DB::transaction(function () use ($collection, $actor, $cleanReason): PigmiCollection {
            $lockedCollection = PigmiCollection::where('id', $collection->id)->lockForUpdate()->firstOrFail();

            if (! $lockedCollection->isVerified()) {
                throw ValidationException::withMessages([
                    'status' => "Only VERIFIED collections can be reversed. Current status: '{$lockedCollection->status}'.",
                ]);
            }

            $account = PigmiCustomerAccount::where('id', $lockedCollection->pigmi_customer_account_id)
                ->lockForUpdate()
                ->firstOrFail();

            $amount = (float) $lockedCollection->amount;
            $verifiedBefore = (float) $account->total_verified_deposits;
            $outstandingBefore = (float) $account->outstanding_balance;
            $verifiedAfter = max(0.00, round($verifiedBefore - $amount, 2));
            $targetAmount = (float) $account->target_amount;

            // An advance payment raises the target when verified, so bring it back down.
            $credit = PigmiCustomerLedger::where('pigmi_collection_id', $lockedCollection->id)
                ->where('entry_type', PigmiCustomerLedger::ENTRY_CREDIT)
                ->first();
            if ($targetAmount > 0 && $credit && $amount > (float) $credit->outstanding_before) {
                $targetBefore = round((float) $credit->verified_deposits_before + (float) $credit->outstanding_before, 2);
                $targetAmount = min($targetAmount, max($verifiedAfter, $targetBefore));
            }

            $outstandingAfter = $targetAmount > 0
                ? max(0.00, round($targetAmount - $verifiedAfter, 2))
                : 0.00;

            $closedDeposit = $account->deposit_id
                && Deposit::whereKey($account->deposit_id)->where('status', Deposit::STATUS_CLOSED)->exists();
            if ($closedDeposit) {
                throw ValidationException::withMessages([
                    'status' => 'The linked deposit is CLOSED and already settled, so its collections cannot be reversed.',
                ]);
            }

            if ($account->deposit_id) {
                $this->reverseSyncedDailyDepositCollection($lockedCollection, $account, $actor, $cleanReason);
            } else {
                app(CommissionService::class)->reverseForPigmiCollection($lockedCollection, $actor, $cleanReason);
            }

            $account->update([
                'target_amount' => $targetAmount,
                'total_verified_deposits' => $verifiedAfter,
                'outstanding_balance' => $outstandingAfter,
                'status' => $account->status === PigmiCustomerAccount::STATUS_COMPLETED
                    ? PigmiCustomerAccount::STATUS_ACTIVE
                    : $account->status,
            ]);

            $lockedCollection->update([
                'status' => PigmiCollection::STATUS_REVERSED,
                'reversal_reason' => $cleanReason,
                'reversed_by' => $actor->id,
                'reversed_at' => now(),
                'active_utr_key' => null,
            ]);

            PigmiCustomerLedger::create([
                'pigmi_customer_account_id' => $account->id,
                'pigmi_collection_id' => $lockedCollection->id,
                'customer_id' => $lockedCollection->customer_id,
                'agent_id' => $lockedCollection->agent_id,
                'branch_id' => $lockedCollection->branch_id,
                'entry_type' => PigmiCustomerLedger::ENTRY_REVERSAL,
                'amount' => $amount,
                'verified_deposits_before' => $verifiedBefore,
                'verified_deposits_after' => $verifiedAfter,
                'outstanding_before' => $outstandingBefore,
                'outstanding_after' => $outstandingAfter,
                'collection_date' => now()->toDateString(),
                'payment_method' => $lockedCollection->payment_method,
                'utr_number' => $lockedCollection->utr_number,
                'receipt_number' => $lockedCollection->receipt_number.'-REV',
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'notes' => "Reversal of {$lockedCollection->collection_number}: {$cleanReason}",
            ]);

            AuditLog::record(
                event: 'pigmi_collection_reversed',
                description: "Reversed Pigmi collection [{$lockedCollection->collection_number}] for ₹".number_format($amount, 2).". Reason: {$cleanReason}.",
                auditable: $lockedCollection,
                oldValues: ['status' => PigmiCollection::STATUS_VERIFIED, 'total_verified_deposits' => $verifiedBefore],
                newValues: ['status' => PigmiCollection::STATUS_REVERSED, 'total_verified_deposits' => $verifiedAfter, 'reversal_reason' => $cleanReason],
                amount: $amount,
                branchId: $lockedCollection->branch_id,
                user: $actor
            );

            $reversed = $lockedCollection->fresh(['customer', 'agent', 'pigmiCustomerAccount', 'branch', 'reverser']);
            $this->notifyAgentOutcome($reversed, 'reversed', $actor);

            return $reversed;
        });
    }

    protected function notifyAgentOutcome(PigmiCollection $collection, string $outcome, ?User $actor = null): void
    {
        try {
            $agent = $collection->agent;
            if (! $agent) {
                return;
            }
            $amt = number_format((float) $collection->amount, 2);
            $custName = $collection->customer?->name ?? 'Customer';
            $isCash = strtoupper((string) $collection->payment_method) === PigmiCollection::PAYMENT_METHOD_CASH;
            $refLabel = $isCash ? "Cash Ref: {$collection->utr_number}" : "UTR: {$collection->utr_number}";

            if ($outcome === 'verified') {
                $this->notificationService->notify(
                    agent: $agent,
                    category: AgentNotification::CATEGORY_PIGMI,
                    type: 'pigmi_collection_verified',
                    title: "Pigmi Payment Verified (₹{$amt})",
                    body: "Collection #{$collection->collection_number} for {$custName} ({$refLabel}) has been verified. Receipt #{$collection->receipt_number} issued.",
                    entityType: PigmiCollection::class,
                    entityId: $collection->id,
                    linkRoute: "/pigmi/collections/{$collection->id}",
                    webLink: route('agent.pigmi.dashboard'),
                    meta: PigmiCollection::STATUS_VERIFIED,
                    performedBy: $actor
                );
            } elseif ($outcome === 'reversed') {
                $this->notificationService->notify(
                    agent: $agent,
                    category: AgentNotification::CATEGORY_PIGMI,
                    type: 'pigmi_collection_reversed',
                    title: "Pigmi Payment Reversed (₹{$amt})",
                    body: "Collection #{$collection->collection_number} for {$custName} ({$refLabel}) was reversed: {$collection->reversal_reason}",
                    entityType: PigmiCollection::class,
                    entityId: $collection->id,
                    linkRoute: "/pigmi/collections/{$collection->id}",
                    webLink: route('agent.pigmi.dashboard'),
                    meta: PigmiCollection::STATUS_REVERSED,
                    performedBy: $actor
                );
            } else {
                $this->notificationService->notify(
                    agent: $agent,
                    category: AgentNotification::CATEGORY_PIGMI,
                    type: 'pigmi_collection_rejected',
                    title: "Pigmi Payment Rejected (₹{$amt})",
                    body: "Collection #{$collection->collection_number} for {$custName} ({$refLabel}) was rejected: {$collection->rejection_reason}",
                    entityType: PigmiCollection::class,
                    entityId: $collection->id,
                    linkRoute: "/pigmi/collections/{$collection->id}",
                    webLink: route('agent.pigmi.dashboard'),
                    meta: PigmiCollection::STATUS_REJECTED,
                    performedBy: $actor
                );
            }
        } catch (\Throwable $e) {
            Log::warning("Pigmi notification error for collection {$collection->collection_number}: ".$e->getMessage());
        }
    }

    /**
     * Synchronize a DD (Daily Deposit) account with its corresponding PigmiCustomerAccount.
     * Leaves standalone accounts untouched if already linked to a different deposit.
     */
    public function syncAccountForDailyDeposit(Deposit $deposit, ?User $actor = null): ?PigmiCustomerAccount
    {
        $deposit->loadMissing('scheme');
        $type = strtoupper((string) ($deposit->deposit_type ?: $deposit->scheme?->scheme_type ?: ''));
        $freq = strtoupper((string) ($deposit->collection_frequency ?: $deposit->scheme?->collection_frequency ?: ''));

        if (! DepositScheme::isDailyDepositType($type) && $freq !== DepositScheme::FREQ_DAILY) {
            return null;
        }

        return DB::transaction(function () use ($deposit, $actor): ?PigmiCustomerAccount {
            $account = PigmiCustomerAccount::withTrashed()
                ->where('customer_id', $deposit->customer_id)
                ->lockForUpdate()
                ->first();

            if ($account && $account->deposit_id !== null && (int) $account->deposit_id !== (int) $deposit->id) {
                return null;
            }

            if ($account && $account->trashed()) {
                $account->restore();
            }

            $totalPaid = round((float) $deposit->collections()->sum('paid_amount'), 2);
            $tenureYears = max(1, min(3, $deposit->getTenureInYears() ?: 1));
            $startDate = $deposit->start_date?->toDateString() ?? now()->toDateString();
            $maturityDate = $deposit->maturity_date?->toDateString()
                ?? Carbon::parse($startDate)->addYearsNoOverflow($tenureYears)->toDateString();
            $interestRate = (float) ($deposit->interest_rate ?: PigmiCustomerAccount::standardRateForTenureYears($tenureYears));
            $assignedAgentId = $deposit->agent_id ?: $account?->assigned_agent_id;
            $status = match (strtoupper((string) $deposit->status)) {
                Deposit::STATUS_CLOSED, Deposit::STATUS_MATURED => PigmiCustomerAccount::STATUS_COMPLETED,
                Deposit::STATUS_REJECTED => PigmiCustomerAccount::STATUS_INACTIVE,
                default => PigmiCustomerAccount::STATUS_ACTIVE,
            };

            $payload = [
                'deposit_id' => $deposit->id,
                'deposit_scheme_id' => $deposit->deposit_scheme_id,
                'assigned_agent_id' => $assignedAgentId,
                'branch_id' => $deposit->branch_id,
                'tenure_years' => $tenureYears,
                'start_date' => $startDate,
                'maturity_date' => $maturityDate,
                'daily_expected_amount' => round((float) $deposit->amount, 2),
                'interest_rate' => $interestRate,
                'total_verified_deposits' => $account
                    ? max((float) $account->total_verified_deposits, $totalPaid)
                    : $totalPaid,
                'status' => $status,
                'assigned_by' => $actor?->id ?? $account?->assigned_by,
                'assigned_at' => $assignedAgentId ? ($account?->assigned_at ?? now()) : null,
            ];

            if ($account) {
                $targetAmount = (float) $account->target_amount;
                $payload['outstanding_balance'] = $targetAmount > 0
                    ? max(0.00, round($targetAmount - (float) $payload['total_verified_deposits'], 2))
                    : 0.00;
                $wasUnlinked = $account->deposit_id === null;
                $account->update($payload);

                if ($wasUnlinked) {
                    AuditLog::record(
                        event: 'pigmi_dd_deposit_linked',
                        description: "Linked Pigmi account [{$account->pigmi_account_number}] to DD deposit [{$deposit->deposit_number}].",
                        auditable: $account,
                        newValues: ['deposit_id' => $deposit->id, 'deposit_scheme_id' => $deposit->deposit_scheme_id],
                        branchId: $deposit->branch_id,
                        user: $actor
                    );
                }

                return $account->fresh(['customer', 'assignedAgent', 'branch', 'deposit']);
            }

            $payload['customer_id'] = $deposit->customer_id;
            $payload['pigmi_account_number'] = $this->numberingService->generateNext('pigmi_account');
            $payload['target_amount'] = 0.00;
            $payload['outstanding_balance'] = 0.00;
            $payload['notes'] = "Auto-synced from DD deposit {$deposit->deposit_number}";

            $created = PigmiCustomerAccount::create($payload);

            AuditLog::record(
                event: 'pigmi_dd_deposit_linked',
                description: "Created Pigmi account [{$created->pigmi_account_number}] synced to DD deposit [{$deposit->deposit_number}].",
                auditable: $created,
                newValues: ['deposit_id' => $deposit->id, 'deposit_scheme_id' => $deposit->deposit_scheme_id],
                branchId: $deposit->branch_id,
                user: $actor
            );

            return $created->fresh(['customer', 'assignedAgent', 'branch', 'deposit']);
        });
    }

    /**
     * Allocate a verified Pigmi collection onto its linked DD deposit's installments
     * so DepositCollection, CollectionPayment, and Commission stay synchronized.
     */
    private function syncVerifiedCollectionToDailyDeposit(
        PigmiCollection $lockedCollection,
        PigmiCustomerAccount $lockedAccount,
        User $actor,
        ?string $remarks = null
    ): void {
        $deposit = Deposit::with(['scheme', 'collections'])
            ->whereKey($lockedAccount->deposit_id)
            ->lockForUpdate()
            ->first();

        if (! $deposit || (! $deposit->isActive() && ! $deposit->isMatured())) {
            return;
        }

        $type = strtoupper((string) ($deposit->deposit_type ?: $deposit->scheme?->scheme_type ?: ''));
        $freq = strtoupper((string) ($deposit->collection_frequency ?: $deposit->scheme?->collection_frequency ?: DepositScheme::FREQ_DAILY));
        if (! DepositScheme::isDailyDepositType($type) && $freq !== DepositScheme::FREQ_DAILY) {
            return;
        }

        $marker = "Synced from Pigmi collection {$lockedCollection->collection_number}";
        if (CollectionPayment::where('deposit_id', $deposit->id)->where('notes', $marker)->exists()) {
            return;
        }

        $remaining = round((float) $lockedCollection->amount, 2);
        $paymentMethod = $lockedCollection->payment_method === PigmiCollection::PAYMENT_METHOD_CASH
            ? DepositCollection::METHOD_CASH
            : DepositCollection::METHOD_UPI;
        $reference = $lockedCollection->utr_number ?: $lockedCollection->receipt_number;
        $collDate = $lockedCollection->collection_date?->toDateString() ?? now()->toDateString();
        $sourcingAgentId = $deposit->agent_id ?? $lockedCollection->agent_id;

        $openInstallments = DepositCollection::where('deposit_id', $deposit->id)
            ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
            ->orderBy('installment_number')
            ->lockForUpdate()
            ->get();

        foreach ($openInstallments as $inst) {
            if ($remaining <= 0) {
                break;
            }

            $dueLeft = $inst->outstanding_amount;
            if ($dueLeft <= 0) {
                continue;
            }

            $apply = min($remaining, $dueLeft);
            $newPaid = round((float) $inst->paid_amount + $apply, 2);
            $isFullyPaid = $newPaid >= round((float) $inst->due_amount, 2);

            CollectionPayment::create([
                'deposit_collection_id' => $inst->id,
                'deposit_id' => $deposit->id,
                'customer_id' => $deposit->customer_id,
                'branch_id' => $deposit->branch_id,
                'agent_id' => $lockedCollection->agent_id,
                'amount' => $apply,
                'penalty_amount' => 0.00,
                'payment_date' => $collDate,
                'payment_method' => $paymentMethod,
                'reference_number' => $reference,
                'collected_by' => $actor->id,
                'notes' => $marker,
            ]);

            $inst->update([
                'paid_amount' => $newPaid,
                'collection_date' => $collDate,
                'payment_method' => $paymentMethod,
                'reference_number' => $reference,
                'collected_by' => $actor->id,
                'status' => $isFullyPaid ? DepositCollection::STATUS_PAID : DepositCollection::STATUS_PARTIAL,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'verification_status' => DepositCollection::VERIFY_VERIFIED,
                'verification_remarks' => $remarks,
            ]);

            $remaining = round($remaining - $apply, 2);
        }

        $lastInstNum = (int) DepositCollection::where('deposit_id', $deposit->id)->max('installment_number');
        $lastDueDate = DepositCollection::where('deposit_id', $deposit->id)->max('due_date');
        $cursorDate = $lastDueDate ? Carbon::parse($lastDueDate) : ($deposit->start_date ? Carbon::parse($deposit->start_date) : Carbon::today());
        $installmentDueAmount = max(1.00, round((float) $deposit->amount, 2));
        $createdIterations = 0;

        while ($remaining > 0 && $createdIterations < 1200) {
            $createdIterations++;
            $lastInstNum++;
            $cursorDate = $cursorDate->copy()->addDay();
            $apply = min($remaining, $installmentDueAmount);
            $isFullyPaid = $apply >= $installmentDueAmount;

            $attributes = [
                'deposit_id' => $deposit->id,
                'customer_id' => $deposit->customer_id,
                'branch_id' => $deposit->branch_id,
                'agent_id' => $sourcingAgentId,
                'installment_number' => $lastInstNum,
                'due_date' => $cursorDate->toDateString(),
                'due_amount' => $installmentDueAmount,
                'paid_amount' => 0.00,
                'status' => DepositCollection::STATUS_DUE,
                'verification_status' => DepositCollection::VERIFY_UNVERIFIED,
                'notes' => "Daily installment synced from Pigmi collection {$lockedCollection->collection_number}",
            ];

            $newInst = DepositCollection::onlyTrashed()
                ->where('deposit_id', $deposit->id)
                ->where('installment_number', $lastInstNum)
                ->lockForUpdate()
                ->first();

            if ($newInst) {
                $newInst->restore();
                $newInst->update($attributes);
            } else {
                $newInst = DepositCollection::create($attributes);
            }

            CollectionPayment::create([
                'deposit_collection_id' => $newInst->id,
                'deposit_id' => $deposit->id,
                'customer_id' => $deposit->customer_id,
                'branch_id' => $deposit->branch_id,
                'agent_id' => $lockedCollection->agent_id,
                'amount' => $apply,
                'penalty_amount' => 0.00,
                'payment_date' => $collDate,
                'payment_method' => $paymentMethod,
                'reference_number' => $reference,
                'collected_by' => $actor->id,
                'notes' => $marker,
            ]);

            $newInst->update([
                'paid_amount' => $apply,
                'collection_date' => $collDate,
                'payment_method' => $paymentMethod,
                'reference_number' => $reference,
                'collected_by' => $actor->id,
                'status' => $isFullyPaid ? DepositCollection::STATUS_PAID : DepositCollection::STATUS_PARTIAL,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'verification_status' => DepositCollection::VERIFY_VERIFIED,
                'verification_remarks' => $remarks,
            ]);

            $remaining = round($remaining - $apply, 2);
        }
    }

    /**
     * Reverse any DepositCollection / CollectionPayment / Commission rows synced from a Pigmi collection.
     *
     * @throws ValidationException
     */
    private function reverseSyncedDailyDepositCollection(
        PigmiCollection $lockedCollection,
        PigmiCustomerAccount $account,
        User $actor,
        string $cleanReason
    ): void {
        $marker = "Synced from Pigmi collection {$lockedCollection->collection_number}";
        $payments = CollectionPayment::where('deposit_id', $account->deposit_id)
            ->where('notes', $marker)
            ->lockForUpdate()
            ->get();

        if ($payments->isEmpty()) {
            return;
        }

        $affectedPaymentIds = $payments->pluck('id')->map(fn ($id) => (int) $id)->all();
        $affectedCollectionIds = $payments->pluck('deposit_collection_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        $commissions = Commission::where('status', '!=', Commission::STATUS_REJECTED)
            ->where(function ($q) use ($affectedCollectionIds, $affectedPaymentIds): void {
                if ($affectedCollectionIds !== []) {
                    $q->whereIn('deposit_collection_id', $affectedCollectionIds);
                }
                if ($affectedPaymentIds !== []) {
                    $q->orWhereIn('collection_payment_id', $affectedPaymentIds);
                }
            })
            ->lockForUpdate()
            ->get();

        if ($commissions->contains(fn (Commission $c): bool => $c->isPaid())) {
            throw ValidationException::withMessages([
                'status' => 'Cannot reverse this Pigmi collection because one or more synced DD deposit commissions have already been PAID.',
            ]);
        }

        // Preserve upfront deposit-level scheduled commissions; only unlink them from the reversed installment.
        $scheduledIds = CommissionRankAllocation::whereIn('commission_ledger_id', $commissions->pluck('id'))
            ->where('source_type', CommissionRankAllocation::SOURCE_DEPOSIT)
            ->pluck('commission_ledger_id');
        if ($scheduledIds->isNotEmpty()) {
            Commission::whereKey($scheduledIds)->update(['deposit_collection_id' => null]);
            $commissions = $commissions->reject(fn (Commission $c): bool => $scheduledIds->contains($c->id));
        }

        $reversedAt = now();
        $rejectionReason = "Pigmi collection [{$lockedCollection->collection_number}] reversed: {$cleanReason}";

        foreach ($commissions as $comm) {
            if (! in_array($comm->status, [Commission::STATUS_PENDING, Commission::STATUS_APPROVED, Commission::STATUS_PAYABLE], true)) {
                continue;
            }

            $oldStatus = $comm->status;
            $comm->update([
                'status' => Commission::STATUS_REJECTED,
                'rejected_by' => $actor->id,
                'rejected_at' => $reversedAt,
                'rejection_reason' => $rejectionReason,
            ]);

            CommissionRankAllocation::where('commission_ledger_id', $comm->id)
                ->where('status', CommissionRankAllocation::STATUS_ACTIVE)
                ->update([
                    'status' => CommissionRankAllocation::STATUS_REVERSED,
                    'active_unique_key' => null,
                ]);

            AuditLog::record(
                event: 'deposit_collection_commission_reversed',
                description: "Commission [{$comm->commission_number}] reversed due to reversal of Pigmi collection [{$lockedCollection->collection_number}]. Reason: {$cleanReason}.",
                auditable: $comm,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => Commission::STATUS_REJECTED, 'rejection_reason' => $rejectionReason],
                amount: (float) $comm->commission_amount,
                branchId: $lockedCollection->branch_id,
                user: $actor
            );
        }

        $today = Carbon::today();
        foreach ($payments as $payment) {
            $instId = (int) $payment->deposit_collection_id;
            $paymentAmount = (float) $payment->amount;
            $payment->delete();

            $inst = DepositCollection::whereKey($instId)->lockForUpdate()->first();
            if (! $inst) {
                continue;
            }

            $newPaid = max(0.00, round((float) $inst->paid_amount - $paymentAmount, 2));
            $hasRemaining = CollectionPayment::where('deposit_collection_id', $inst->id)->exists();
            $wasAutoCreated = str_starts_with((string) ($inst->notes ?? ''), 'Daily installment synced from Pigmi collection '.$lockedCollection->collection_number);

            if ($newPaid <= 0 && ! $hasRemaining) {
                $inst->update([
                    'paid_amount' => 0.00,
                    'status' => $wasAutoCreated
                        ? DepositCollection::STATUS_CANCELLED
                        : (($inst->due_date && $inst->due_date->lt($today)) ? DepositCollection::STATUS_OVERDUE : DepositCollection::STATUS_DUE),
                    'collection_date' => null,
                    'payment_method' => null,
                    'reference_number' => null,
                    'collected_by' => null,
                    'verified_by' => null,
                    'verified_at' => null,
                    'verification_status' => DepositCollection::VERIFY_UNVERIFIED,
                    'verification_remarks' => null,
                ]);
                if ($wasAutoCreated) {
                    $inst->delete();
                }
            } else {
                $inst->update([
                    'paid_amount' => $newPaid,
                    'status' => $newPaid <= 0
                        ? (($inst->due_date && $inst->due_date->lt($today)) ? DepositCollection::STATUS_OVERDUE : DepositCollection::STATUS_DUE)
                        : DepositCollection::STATUS_PARTIAL,
                ]);
            }
        }
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? '');
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return $sqlState === '23000'
            || $sqlState === '23505'
            || $driverCode === 1062
            || $driverCode === 19
            || str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry');
    }

    /**
     * @param  string[]  $columns
     */
    private function isUniqueViolationFor(QueryException $e, array $columns): bool
    {
        if (! $this->isUniqueViolation($e)) {
            return false;
        }

        $message = strtolower($e->getMessage());
        foreach ($columns as $column) {
            if (str_contains($message, strtolower($column))) {
                return true;
            }
        }

        return false;
    }
}
