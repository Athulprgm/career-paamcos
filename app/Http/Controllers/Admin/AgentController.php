<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AccountWelcomeMail;
use App\Mail\AgentLoginLinkMail;
use App\Models\Agent;
use App\Models\AgentDeviceToken;
use App\Models\AgentProfileChangeRequest;
use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CareerHistory;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\Lead;
use App\Models\PromotionRequest;
use App\Models\Role;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Models\Staff;
use App\Models\User;
use App\Services\AgentNotificationService;
use App\Services\CareerPerformanceService;
use App\Services\NumberingService;
use App\Services\PasswordGeneratorService;
use App\Services\ProfileImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AgentController extends Controller
{
    /**
     * Get branch restriction for the current user.
     * Null means user is Super Admin (unrestricted).
     */
    protected function getRestrictedBranchId(): ?int
    {
        $user = auth()->user();
        if ($user && $user->isSuperAdmin()) {
            return null;
        }
        if ($user && $user->isBranchAdmin() && ! $user->branch_id) {
            abort(403, 'Access denied: No branch assigned to your account.');
        }

        return $user ? ($user->branch_id ?? $user->staffProfile?->branch_id ?? $user->agentProfile?->branch_id) : null;
    }

    /**
     * Enforce branch restriction on a specific branch ID.
     * Null-branch (free-field / central) agents are strictly restricted to Super Admin.
     */
    protected function authorizeBranchAccess(?int $branchId): void
    {
        $restricted = $this->getRestrictedBranchId();
        if ($restricted !== null && ($branchId === null || (int) $branchId !== (int) $restricted)) {
            abort(403, 'Unauthorized access: You are restricted to your assigned branch.');
        }
    }

    /**
     * Prevent non-Super-Admin users from accessing or modifying the Super Admin agent profile.
     */
    protected function authorizeNonSuperAdminAgent(Agent $agent): void
    {
        $agent->loadMissing('user.roles');
        if ($agent->isSuperAdmin() && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Unauthorized access: You cannot modify the Super Admin profile.');
        }
    }

    public function index(Request $request)
    {
        $restrictedBranchId = $this->getRestrictedBranchId();

        $countOwnDeposits = ['selfDeposits' => fn ($q) => $q->where('status', '!=', Deposit::STATUS_REJECTED)];

        $query = Agent::normalAgents()
            ->with(['branch', 'rank', 'reportingStaff', 'parentAgent', 'user.roles'])
            ->withCount($countOwnDeposits);

        // Structural branch restriction: branch-bound users only see agents in their assigned branch
        if ($restrictedBranchId !== null) {
            $query->where('branch_id', $restrictedBranchId);
        } elseif ($request->filled('branch_id')) {
            if ($request->branch_id === 'free' || $request->branch_id === 'none') {
                $query->whereNull('branch_id');
            } else {
                $query->where('branch_id', $request->branch_id);
            }
        }

        // Search
        if ($request->filled('search')) {
            $query->search($request->search);
        }

        // Rank filter
        if ($request->filled('rank_id')) {
            $query->where('rank_id', $request->rank_id);
        }

        // Status filter
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Default to hierarchy tree view; switch to flat table view on demand
        $viewMode = $request->input('view') === 'table' ? 'table' : 'tree';

        if ($viewMode === 'table') {
            $agents = $query->orderBy('name')->paginate(15)->withQueryString();
            $agentTree = collect();
        } else {
            $agents = $query->orderBy('name')->get();
            $hasActiveFilter = $request->filled('search') || $request->filled('rank_id') || $request->filled('status') || $request->filled('branch_id');
            $ddAgent = Agent::getDeputyDirectorAgent();
            if ($ddAgent && ! $agents->contains('id', $ddAgent->id) && $restrictedBranchId === null && ! $hasActiveFilter) {
                $agents->prepend($ddAgent->loadCount($countOwnDeposits));
            }
            $agentTree = $this->buildAgentTree($agents);
        }

        // Branches for filter dropdown
        $branches = $restrictedBranchId !== null
            ? Branch::where('id', $restrictedBranchId)->get()
            : Branch::active()->orderBy('name')->get();

        $ranks = AgentRank::active()->orderBy('level', 'asc')->orderBy('name')->get();

        // Summary KPI statistics (normal agents only — excludes dedicated Pigmi collection agents)
        $statsBaseQuery = Agent::normalAgents();
        if ($restrictedBranchId !== null) {
            $statsBaseQuery->where('branch_id', $restrictedBranchId);
        }
        $totalCount = (clone $statsBaseQuery)->count();
        $activeCount = (clone $statsBaseQuery)->where('status', Agent::STATUS_ACTIVE)->count();
        $pendingCount = (clone $statsBaseQuery)->where('status', Agent::STATUS_PENDING)->count();
        $inactiveCount = (clone $statsBaseQuery)->whereIn('status', [Agent::STATUS_INACTIVE, Agent::STATUS_REJECTED])->count();

        return view('admin.agents.index', compact(
            'agents',
            'branches',
            'ranks',
            'restrictedBranchId',
            'agentTree',
            'viewMode',
            'totalCount',
            'activeCount',
            'pendingCount',
            'inactiveCount'
        ));
    }

    /**
     * Build the upline → downline hierarchy from a flat agent collection.
     *
     * Agents whose parent is outside the current (filtered) set — or whose
     * upline chain would form a cycle — are returned as tree roots.
     *
     * @param  Collection<int, Agent>  $agents
     * @return Collection<int, Agent>
     */
    protected function buildAgentTree(Collection $agents): Collection
    {
        $byId = $agents->keyBy('id');
        $roots = collect();

        foreach ($agents as $agent) {
            $agent->setRelation('treeChildren', collect());
        }

        foreach ($agents as $agent) {
            $parentId = $agent->parent_agent_id;
            $parent = $parentId !== null ? $byId->get($parentId) : null;

            if ($parent === null || $this->wouldCreateCycle($agent, $parent, $byId)) {
                $roots->push($agent);

                continue;
            }

            $parent->treeChildren->push($agent);
        }

        // Deputy Director is top in the agent tree:
        // Ensure Deputy Director (Rank 12) always appears first at the top of the hierarchy tree roots.
        return $roots->sortBy(function (Agent $agent) {
            $level = (int) ($agent->rank?->level ?? $agent->careerLevel?->level ?? 0);

            return $level === 12 ? -1 : 0;
        })->values();
    }

    /**
     * Walk the upline chain to ensure attaching $child under $parent cannot loop.
     *
     * @param  Collection<int, Agent>  $byId
     */
    protected function wouldCreateCycle(Agent $child, Agent $parent, Collection $byId): bool
    {
        $visited = [$child->id => true];
        $current = $parent;

        while ($current !== null && ! array_key_exists($current->id, $visited)) {
            $visited[$current->id] = true;
            $current = $current->parent_agent_id !== null
                ? $byId->get($current->parent_agent_id)
                : null;
        }

        return $current !== null;
    }

    public function create()
    {
        $restrictedBranchId = $this->getRestrictedBranchId();

        $branches = $restrictedBranchId !== null
            ? Branch::where('id', $restrictedBranchId)->get()
            : Branch::active()->orderBy('name')->get();

        $ranks = AgentRank::active()->orderBy('level', 'asc')->orderBy('name')->get();

        // Potential reporting staff: all active staff for Super Admin, or scoped to branch
        $staffQuery = Staff::active()->with('branch')->orderBy('name');
        if ($restrictedBranchId !== null) {
            $staffQuery->where('branch_id', $restrictedBranchId);
        }
        $staffMembers = $staffQuery->get();

        // Potential parent upline agents: scoped to branch for branch-restricted users
        $parentAgentsQuery = Agent::normalAgents()->active()->with(['branch', 'rank'])->orderBy('name');
        if ($restrictedBranchId !== null) {
            $parentAgentsQuery->where('branch_id', $restrictedBranchId);
        }
        $parentAgents = $parentAgentsQuery->get();

        // Auto-suggest next sequential Agent ID
        try {
            $suggestedAgentId = app(NumberingService::class)->previewNext('agent');
        } catch (\Throwable) {
            $suggestedAgentId = 'PAG'.date('my').'2';
        }

        $ddAgent = Agent::getDeputyDirectorAgent();

        return view('admin.agents.create', compact('branches', 'ranks', 'staffMembers', 'parentAgents', 'ddAgent', 'restrictedBranchId', 'suggestedAgentId'));
    }

    /**
     * Provide the next available Agent ID / Code via JSON for dynamic UI auto-generation.
     */
    public function nextId(Request $request)
    {
        $name = $request->input('name');
        $joiningDate = $request->input('joining_date');

        try {
            $nextId = app(NumberingService::class)->previewAgentId($name, $joiningDate);
        } catch (\Throwable) {
            $nextId = 'PAG'.date('my').'2';
        }

        return response()->json([
            'success' => true,
            'agent_id' => $nextId,
        ]);
    }

    public function store(Request $request)
    {
        $restrictedBranchId = $this->getRestrictedBranchId();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'agent_id' => array_merge(['nullable', 'string', 'max:50'], Agent::uniqueCodeValidationRules()),
            'email' => [
                'required',
                'email',
                'max:255',
                Agent::uniqueEmailValidationRule(),
                Rule::unique('users', 'email'),
                function ($attribute, $value, $fail): void {
                    if (User::whereRaw('LOWER(email) = ?', [strtolower((string) $value)])->exists()) {
                        $fail('This email address is already registered to another user account.');
                    }
                },
            ],
            'password' => ['nullable', 'string', 'min:6'],
            'phone' => ['required', 'string', 'max:20'],
            'place' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'rank_id' => ['required', 'integer', 'exists:ranks,id'],
            'parent_agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'reporting_staff_id' => ['nullable', 'integer', 'exists:staff,id'],
            'joining_date' => ['required', 'date'],
            'status' => ['required', 'in:active,inactive,pending'],
            'profile_image' => ['nullable', 'string'],
            'profile_image_file' => ['nullable', 'image', 'max:5120'],
        ], [
            'agent_id.unique' => 'This Agent ID / Code is already registered.',
            'email.unique' => 'This email address is already registered to another agent.',
            'rank_id.exists' => 'The selected agent rank is invalid.',
            'branch_id.exists' => 'The selected branch is invalid.',
            'profile_image_file.image' => 'The profile image must be an image file (JPG, PNG, WebP).',
            'profile_image_file.max' => 'The profile image must not exceed 5MB.',
        ]);

        $this->authorizeBranchAccess(! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null);

        $rawPassword = $request->filled('password')
            ? (string) $request->input('password')
            : PasswordGeneratorService::generate(10);

        // Auto-generate agent ID if left empty: PAG + MM + YY + sequence (e.g. PAG11261)
        $agentId = ! empty($validated['agent_id'])
            ? trim((string) $validated['agent_id'])
            : Agent::generateAgentId($validated['name'], $validated['joining_date'] ?? null);

        if (! empty($validated['agent_id'])) {
            app(NumberingService::class)->recordUsage('agent', $agentId);
        }

        $profileImagePath = null;
        if ($request->hasFile('profile_image_file')) {
            $profileImagePath = app(ProfileImageService::class)->saveImage($request->file('profile_image_file'));
        } elseif ($request->filled('profile_image')) {
            $profileImagePath = app(ProfileImageService::class)->saveImage($request->input('profile_image'));
        }

        // Default to Deputy Director (top in agent tree) if no parent sponsor selected
        $parentAgentId = ! empty($validated['parent_agent_id'])
            ? (int) $validated['parent_agent_id']
            : Agent::getDeputyDirectorAgent()?->id;

        $agent = Agent::create([
            'name' => $validated['name'],
            'agent_id' => $agentId,
            'member_code' => $agentId,
            'email' => $validated['email'],
            'password' => Hash::make($rawPassword),
            'phone' => $validated['phone'],
            'place' => $validated['place'] ?? null,
            'address' => $validated['address'] ?? null,
            'branch_id' => ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'rank_id' => $validated['rank_id'],
            'parent_agent_id' => $parentAgentId,
            'reporting_staff_id' => $validated['reporting_staff_id'] ?? null,
            'joining_date' => $validated['joining_date'],
            'status' => $validated['status'],
            'profile_image' => $profileImagePath,
        ]);

        $this->syncAgentUser($agent, $rawPassword);
        $agent->saveViewablePassword($rawPassword);

        // Dispatch Welcome Credentials Email
        $emailDispatched = false;
        if ($request->boolean('send_welcome_email', true) && ! empty($agent->email)) {
            try {
                $agent->loadMissing(['branch', 'rank']);
                $loginLink = $agent->generateLoginLink();
                Mail::to($agent->email)->send(new AccountWelcomeMail(
                    recipientName: $agent->name,
                    accountType: 'Agent',
                    loginEmail: $agent->email,
                    rawPassword: $rawPassword,
                    loginUrl: route('agent.login'),
                    identifier: $agent->agent_id,
                    branchName: $agent->branch?->name,
                    roleOrRank: $agent->rank?->name,
                    customMessage: 'Your agent account has been created. You can now access the agent workspace and start tracking your network, customers, and commissions.',
                    magicLoginUrl: $loginLink
                ));
                $emailDispatched = true;
            } catch (\Throwable $e) {
                Log::warning("Could not dispatch agent welcome credentials email to [{$agent->email}]: ".$e->getMessage());
            }
        }

        AuditLog::record(
            event: 'agent_created',
            description: "Created agent [{$agent->name}] ({$agent->agent_id}).",
            auditable: $agent,
            newValues: $agent->only(['name', 'agent_id', 'email', 'phone', 'place', 'address', 'branch_id', 'rank_id', 'status'])
        );

        $flashMessage = "Agent '{$agent->name}' created successfully.";
        if ($emailDispatched) {
            $flashMessage .= " Welcome email with login credentials has been sent to {$agent->email}.";
        }

        return redirect()->route('admin.agents.index')
            ->with('success', $flashMessage);
    }

    public function show(Agent $agent)
    {
        $this->authorizeBranchAccess($agent->branch_id);
        $this->authorizeNonSuperAdminAgent($agent);

        if ($agent->isPigmiOnly()) {
            return redirect()->route('admin.pigmi.agents.show', $agent);
        }

        $agentRelations = ['branch', 'rank', 'reportingStaff.position', 'parentAgent.rank', 'downlineAgents.rank', 'user.roles'];
        $agent->load($agentRelations);

        // 1. Deposit Performance
        $depositPerformance = [
            'total_count' => $agent->deposits()->count(),
            'active_count' => $agent->deposits()->where('status', Deposit::STATUS_ACTIVE)->count(),
            'active_volume' => (float) $agent->deposits()->where('status', Deposit::STATUS_ACTIVE)->sum('amount'),
            'total_volume' => (float) $agent->deposits()->sum('amount'),
        ];

        // 2. Customer Summary
        $totalCustomersCount = $agent->customers()->count();
        $activeCustomersCount = $agent->customers()->where('status', Customer::STATUS_ACTIVE)->count();

        // 3. Collection Performance
        $collectionPerformance = [
            'paid_count' => DepositCollection::where('agent_id', $agent->id)->where('status', DepositCollection::STATUS_PAID)->count(),
            'paid_volume' => (float) DepositCollection::where('agent_id', $agent->id)->sum('paid_amount'),
            'due_count' => DepositCollection::where('agent_id', $agent->id)->whereIn('status', [DepositCollection::STATUS_DUE, DepositCollection::STATUS_PARTIAL, DepositCollection::STATUS_OVERDUE])->count(),
            'outstanding_volume' => (float) DepositCollection::where('agent_id', $agent->id)
                ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
                ->sum(DB::raw('due_amount - paid_amount')),
        ];

        // 4. Commission Summary
        $commissionSummary = [
            'total_earned' => (float) Commission::where('agent_id', $agent->id)->where('status', '!=', Commission::STATUS_REJECTED)->sum('commission_amount'),
            'paid' => (float) Commission::where('agent_id', $agent->id)->where('status', Commission::STATUS_PAID)->sum('commission_amount'),
            'pending' => (float) Commission::where('agent_id', $agent->id)->where('status', Commission::STATUS_PENDING)->sum('commission_amount'),
            'payable' => (float) Commission::where('agent_id', $agent->id)->where('status', Commission::STATUS_PAYABLE)->sum('commission_amount'),
        ];

        // 5. Career & Target Performance
        $targetAchievement = app(CareerPerformanceService::class)->calculateTargetAchievement($agent);
        $agent->refresh()->load($agentRelations);
        $careerPerformance = [
            'current_rank' => $agent->rank,
            'promotion_requests_count' => PromotionRequest::where('agent_id', $agent->id)->count(),
            'latest_promotion' => PromotionRequest::where('agent_id', $agent->id)->with(['proposedLevel', 'currentLevel'])->latest()->first(),
        ];

        // 6. Business Leads
        $agentLeads = $agent->leads()
            ->with(['interestedScheme', 'convertedCustomer'])
            ->latest('id')
            ->limit(10)
            ->get();
        $totalLeadsCount = $agent->leads()->count();
        $newLeadsCount = $agent->leads()->where('status', Lead::STATUS_NEW)->count();
        $convertedLeadsCount = $agent->leads()->where('status', Lead::STATUS_CONVERTED)->count();

        $pendingProfileRequest = AgentProfileChangeRequest::where('agent_id', $agent->id)
            ->where('status', 'pending')
            ->latest()
            ->first();

        $branches = Branch::active()->orderBy('name')->get();
        $agentLoginLink = route('agent.login');

        $shareAccount = ShareAccount::where('agent_id', $agent->id)->first();
        $approvedShareInvoices = ShareTransaction::with(['shareAccount', 'branch', 'approver'])
            ->where('agent_id', $agent->id)
            ->where('status', ShareTransaction::STATUS_APPROVED)
            ->latest('approved_at')
            ->latest('id')
            ->get();
        $pendingShareCount = ShareTransaction::where('agent_id', $agent->id)
            ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
            ->count();

        return view('admin.agents.show', compact(
            'agent',
            'agentLoginLink',
            'branches',
            'depositPerformance',
            'totalCustomersCount',
            'activeCustomersCount',
            'collectionPerformance',
            'commissionSummary',
            'careerPerformance',
            'targetAchievement',
            'agentLeads',
            'totalLeadsCount',
            'newLeadsCount',
            'convertedLeadsCount',
            'pendingProfileRequest',
            'shareAccount',
            'approvedShareInvoices',
            'pendingShareCount'
        ));
    }

    public function edit(Agent $agent)
    {
        $this->authorizeBranchAccess($agent->branch_id);
        $this->authorizeNonSuperAdminAgent($agent);

        $restrictedBranchId = $this->getRestrictedBranchId();

        $branches = $restrictedBranchId !== null
            ? Branch::where('id', $restrictedBranchId)->get()
            : Branch::active()->orderBy('name')->get();

        $ranks = AgentRank::active()->orderBy('level', 'asc')->orderBy('name')->get();

        // Staff members: Super Admin can pick staff from any branch; branch-restricted user is scoped
        $staffQuery = Staff::active()->with('branch')->orderBy('name');
        if ($restrictedBranchId !== null) {
            $staffQuery->where('branch_id', $restrictedBranchId);
        }
        $staffMembers = $staffQuery->get();

        // Potential parent upline agents: scoped to branch for branch-restricted users
        $parentAgentsQuery = Agent::normalAgents()->active()->where('id', '!=', $agent->id)->with(['branch', 'rank'])->orderBy('name');
        if ($restrictedBranchId !== null) {
            $parentAgentsQuery->where('branch_id', $restrictedBranchId);
        }
        $parentAgents = $parentAgentsQuery->get();
        $ddAgent = Agent::getDeputyDirectorAgent();

        return view('admin.agents.edit', compact('agent', 'branches', 'ranks', 'staffMembers', 'parentAgents', 'ddAgent', 'restrictedBranchId'));
    }

    public function update(Request $request, Agent $agent)
    {
        $this->authorizeBranchAccess($agent->branch_id);
        $this->authorizeNonSuperAdminAgent($agent);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'agent_id' => array_merge(['required', 'string', 'max:50'], Agent::uniqueCodeValidationRules($agent->id)),
            'email' => [
                'required',
                'email',
                'max:255',
                Agent::uniqueEmailValidationRule($agent->id),
                Rule::unique('users', 'email')->ignore($agent->user_id),
                function ($attribute, $value, $fail) use ($agent): void {
                    $query = User::whereRaw('LOWER(email) = ?', [strtolower((string) $value)]);
                    if ($agent->user_id) {
                        $query->where('id', '!=', $agent->user_id);
                    }
                    if ($query->exists()) {
                        $fail('This email address is already registered to another user account.');
                    }
                },
            ],
            'password' => ['nullable', 'string', 'min:6'],
            'phone' => ['required', 'string', 'max:20'],
            'place' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'rank_id' => ['required', 'integer', 'exists:ranks,id'],
            'parent_agent_id' => [
                'nullable',
                'integer',
                'exists:agents,id',
                function ($attribute, $value, $fail) use ($agent) {
                    if ($value && (int) $value === (int) $agent->id) {
                        $fail('An agent cannot be their own parent upline agent.');

                        return;
                    }
                    if ($value && Agent::wouldCreateHierarchyCycle($agent, (int) $value)) {
                        $fail('Circular hierarchy detected: assigning this parent agent would create an upline loop.');
                    }
                },
            ],
            'reporting_staff_id' => [
                'nullable',
                'integer',
                'exists:staff,id',
            ],
            'joining_date' => ['required', 'date'],
            'status' => ['required', 'in:active,inactive,pending,rejected'],
            'profile_image' => ['nullable', 'string'],
            'profile_image_file' => ['nullable', 'image', 'max:5120'],
            'remove_profile_image' => ['nullable', 'boolean'],
        ], [
            'agent_id.unique' => 'This Agent ID is already registered.',
            'email.unique' => 'This email address is already registered to another agent.',
            'rank_id.exists' => 'The selected agent rank is invalid.',
            'branch_id.exists' => 'The selected branch is invalid.',
            'profile_image_file.image' => 'The profile image must be an image file (JPG, PNG, WebP).',
            'profile_image_file.max' => 'The profile image must not exceed 5MB.',
        ]);

        $this->authorizeBranchAccess(! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null);

        $oldRankId = (int) $agent->rank_id;
        $newRankId = (int) $validated['rank_id'];

        // Security check: Only Super Admin can directly adjust designations outside promotion workflow
        if ($oldRankId !== $newRankId && ! auth()->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action: Direct designation changes are prohibited. Please submit a Promotion Request.');
        }

        // Audit & history logging for manual adjustment by Super Admin
        if ($oldRankId !== $newRankId && auth()->user()->isSuperAdmin()) {
            CareerHistory::create([
                'agent_id' => $agent->id,
                'previous_level_id' => $oldRankId,
                'new_level_id' => $newRankId,
                'promotion_date' => now()->toDateString(),
                'approved_by' => auth()->id(),
                'action' => CareerHistory::ACTION_MANUAL_ADJUSTMENT,
                'remarks' => 'Manual designation adjustment by Super Admin via Agent Profile edit.',
            ]);
        }

        $rawPassword = $request->filled('password') ? (string) $request->input('password') : null;

        $oldValues = $agent->only(['name', 'agent_id', 'email', 'phone', 'place', 'address', 'branch_id', 'rank_id', 'parent_agent_id', 'status', 'profile_image']);

        $profileImagePath = $agent->profile_image;
        if ($request->boolean('remove_profile_image')) {
            app(ProfileImageService::class)->deleteImage($agent->profile_image);
            $profileImagePath = null;
        } elseif ($request->hasFile('profile_image_file')) {
            $profileImagePath = app(ProfileImageService::class)->saveImage($request->file('profile_image_file'), $agent->profile_image);
        } elseif ($request->filled('profile_image') && str_starts_with($request->input('profile_image'), 'data:image/')) {
            $profileImagePath = app(ProfileImageService::class)->saveImage($request->input('profile_image'), $agent->profile_image);
        }

        $parentAgentId = $agent->parent_agent_id;
        if ($request->has('parent_agent_id')) {
            $parentAgentId = ! empty($validated['parent_agent_id'])
                ? (int) $validated['parent_agent_id']
                : ($agent->isDeputyDirector() ? null : Agent::getDeputyDirectorAgent()?->id);
        }

        $updateData = [
            'name' => $validated['name'],
            'agent_id' => $validated['agent_id'],
            'member_code' => $validated['agent_id'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'place' => $validated['place'] ?? null,
            'address' => $validated['address'] ?? null,
            'branch_id' => ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'rank_id' => $validated['rank_id'],
            'parent_agent_id' => $parentAgentId,
            'reporting_staff_id' => $request->has('reporting_staff_id') ? ($validated['reporting_staff_id'] ?? null) : $agent->reporting_staff_id,
            'joining_date' => $validated['joining_date'],
            'status' => $validated['status'],
            'profile_image' => $profileImagePath,
        ];

        if ($rawPassword !== null) {
            $updateData['password'] = Hash::make($rawPassword);
        }

        $this->authorizeRecruitStatusChange($agent, $validated['status']);

        Agent::releaseTrashedUniqueConflicts($validated['agent_id'], $validated['email'], $agent->id);

        $agent->update($updateData);

        if ($agent->user) {
            $agent->user->loadMissing('roles');
            if ($agent->isSuperAdmin() || (! $agent->user->isAdmin() && ! $agent->user->isStaff())) {
                $userSyncData = [
                    'name' => $agent->name,
                    'email' => $agent->email,
                    'profile_image' => $agent->profile_image,
                ];
                if (! $agent->user->isSuperAdmin()) {
                    $userSyncData['branch_id'] = $agent->branch_id;
                }
                $agent->user->update($userSyncData);
            }
        }

        if ($rawPassword !== null) {
            $this->syncAgentUser($agent, $rawPassword);
            $agent->saveViewablePassword($rawPassword);
        } elseif (! $agent->user_id || $profileImagePath !== $agent->getOriginal('profile_image')) {
            $this->syncAgentUser($agent, null);
        }

        $emailDispatched = false;
        if ($rawPassword !== null && $request->boolean('send_welcome_email') && ! empty($agent->email)) {
            try {
                $agent->loadMissing(['branch', 'rank']);
                $loginLink = $agent->generateLoginLink();
                Mail::to($agent->email)->send(new AccountWelcomeMail(
                    recipientName: $agent->name,
                    accountType: 'Agent',
                    loginEmail: $agent->email,
                    rawPassword: $rawPassword,
                    loginUrl: route('agent.login'),
                    identifier: $agent->agent_id,
                    branchName: $agent->branch?->name,
                    roleOrRank: $agent->rank?->name,
                    customMessage: 'Your agent portal login password has been updated by an administrator.',
                    magicLoginUrl: $loginLink
                ));
                $emailDispatched = true;
            } catch (\Throwable $e) {
                Log::warning("Could not dispatch updated agent credentials email to [{$agent->email}]: ".$e->getMessage());
            }
        }

        AuditLog::record(
            event: 'agent_updated',
            description: "Updated agent [{$agent->name}] ({$agent->agent_id}).",
            auditable: $agent,
            oldValues: $oldValues,
            newValues: $agent->only(['name', 'agent_id', 'email', 'phone', 'place', 'address', 'branch_id', 'rank_id', 'status'])
        );

        $flashMessage = "Agent '{$agent->name}' updated successfully.";
        if ($emailDispatched) {
            $flashMessage .= ' Updated credentials email has been dispatched.';
        }

        return redirect()->route('admin.agents.index')
            ->with('success', $flashMessage);
    }

    public function toggleStatus(Agent $agent)
    {
        $this->authorizeBranchAccess($agent->branch_id);
        $this->authorizeNonSuperAdminAgent($agent);

        $newStatus = $agent->status === 'active' ? 'inactive' : 'active';
        $this->authorizeRecruitStatusChange($agent, $newStatus);
        $agent->update(['status' => $newStatus]);

        if ($newStatus !== 'active') {
            $agent->user?->tokens()->delete();
            AgentDeviceToken::where('agent_id', $agent->id)->update(['is_active' => false]);
        }

        $actionWord = $newStatus === 'active' ? 'activated' : 'deactivated';

        AuditLog::record(
            event: 'agent_status_toggled',
            description: "Agent [{$agent->name}] has been {$actionWord}.",
            auditable: $agent,
            newValues: ['status' => $newStatus]
        );

        try {
            app(AgentNotificationService::class)->notifyAccountStatusEvent(
                $agent,
                $newStatus === 'active' ? 'activated' : 'deactivated'
            );
        } catch (\Throwable $e) {
            Log::warning("Agent status toggle notification error: {$e->getMessage()}");
        }

        return redirect()->back()
            ->with('success', "Agent '{$agent->name}' has been {$actionWord}.");
    }

    public function destroy(Agent $agent)
    {
        $this->authorizeBranchAccess($agent->branch_id);
        $this->authorizeNonSuperAdminAgent($agent);

        if (! auth()->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action: Only Super Admin can delete agents.');
        }

        if ($agent->isSuperAdmin()) {
            abort(403, 'Unauthorized action: The Super Admin agent profile cannot be deleted.');
        }

        if ($agent->downlineAgents()->exists()) {
            return redirect()->back()
                ->with('error', "Cannot delete agent '{$agent->name}': They currently have direct downline agents in their network. Please reassign those downlines or deactivate this agent instead.");
        }

        if ($agent->customers()->exists()) {
            return redirect()->back()
                ->with('error', "Cannot delete agent '{$agent->name}': They currently have customer accounts assigned. Please reassign those customers or deactivate this agent instead.");
        }

        if ($agent->deposits()->exists() || $agent->collections()->exists()) {
            return redirect()->back()
                ->with('error', "Cannot delete agent '{$agent->name}': Financial deposits or collection records are linked to this agent. You can deactivate this agent instead.");
        }

        $agentName = $agent->name;
        $agentId = $agent->agent_id;
        $oldValues = $agent->only(['name', 'agent_id', 'email', 'phone', 'branch_id', 'rank_id', 'status']);

        DB::transaction(function () use ($agent, $agentName, $agentId, $oldValues) {
            // Delete associated user login account if exists and not super admin
            if ($agent->user && ! $agent->user->isSuperAdmin()) {
                $agent->user->roles()->detach();
                $agent->user->delete();
            }

            // Soft-delete the agent record
            $agent->delete();

            AuditLog::record(
                event: 'agent_deleted',
                description: 'Super Admin ['.auth()->user()->name."] deleted agent [{$agentName}] ({$agentId}).",
                auditable: $agent,
                oldValues: $oldValues
            );
        });

        return redirect()->route('admin.agents.index')
            ->with('success', "Agent '{$agentName}' ({$agentId}) deleted successfully.");
    }

    /**
     * Verify and accept a recruited or pending agent into active service (Super Admin only).
     * Super Admin can assign/confirm any branch or place upon acceptance.
     */
    public function accept(Request $request, Agent $agent)
    {
        $this->authorizeBranchAccess($agent->branch_id);

        if (! auth()->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action: Only Super Admin can verify and accept recruited agents.');
        }

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'place' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'reporting_staff_id' => ['nullable', 'integer', 'exists:staff,id'],
        ]);

        $oldStatus = $agent->status;
        $oldBranchId = $agent->branch_id;

        $updateData = [
            'status' => Agent::STATUS_ACTIVE,
            'branch_id' => ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
        ];
        if ($request->has('place')) {
            $updateData['place'] = $validated['place'];
        }
        if ($request->has('address')) {
            $updateData['address'] = $validated['address'];
        }
        if (! empty($validated['reporting_staff_id'])) {
            $updateData['reporting_staff_id'] = (int) $validated['reporting_staff_id'];
        }

        $agent->update($updateData);

        if ($agent->user) {
            $agent->user->update([
                'branch_id' => $agent->branch_id,
                'email_verified_at' => $agent->user->email_verified_at ?? now(),
            ]);
        }

        $branchName = $agent->branch?->name ?? 'Free Field';
        $placeText = $agent->place ? " (Place: {$agent->place})" : '';

        // Dispatch Welcome / Acceptance notification email
        $emailDispatched = false;
        if (! empty($agent->email)) {
            try {
                $agent->loadMissing(['branch', 'rank']);
                $loginLink = $agent->generateLoginLink();
                Mail::to($agent->email)->send(new AccountWelcomeMail(
                    recipientName: $agent->name,
                    accountType: 'Agent',
                    loginEmail: $agent->email,
                    rawPassword: '(Your configured account password)',
                    loginUrl: route('agent.login'),
                    identifier: $agent->agent_id,
                    branchName: $agent->branch?->name,
                    roleOrRank: $agent->rank?->name,
                    customMessage: 'Congratulations! Your agent registration has been officially verified and accepted by Central Administration. Your Free Field agent account is now fully active.',
                    magicLoginUrl: $loginLink
                ));
                $emailDispatched = true;
            } catch (\Throwable $e) {
                Log::warning("Could not dispatch agent acceptance email to [{$agent->email}]: ".$e->getMessage());
            }
        }

        AuditLog::record(
            event: 'agent_verified',
            description: 'Super Admin ['.auth()->user()->name."] verified and accepted agent [{$agent->name}] ({$agent->agent_id}) assigned to [{$branchName}]{$placeText}.",
            auditable: $agent,
            oldValues: ['status' => $oldStatus, 'branch_id' => $oldBranchId],
            newValues: ['status' => Agent::STATUS_ACTIVE, 'branch_id' => $agent->branch_id, 'place' => $agent->place]
        );

        try {
            $notificationService = app(AgentNotificationService::class);
            $notificationService->notifyAccountStatusEvent($agent, 'activated');
            if ($agent->parent_agent_id) {
                $notificationService->notifyDownlineEvent($agent, 'activated');
            }
        } catch (\Throwable $e) {
            Log::warning("Agent accept notification error: {$e->getMessage()}");
        }

        $flashMessage = "Agent '{$agent->name}' ({$agent->agent_id}) has been verified, accepted, and assigned to {$branchName}{$placeText} successfully.";
        if ($emailDispatched) {
            $flashMessage .= " An official activation email has been sent to {$agent->email}.";
        }

        return redirect()->back()
            ->with('success', $flashMessage);
    }

    /**
     * Reject a recruited agent application (Super Admin only).
     */
    public function reject(Agent $agent)
    {
        $this->authorizeBranchAccess($agent->branch_id);

        if (! auth()->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action: Only Super Admin can reject agent applications.');
        }

        $oldStatus = $agent->status;
        $agent->update(['status' => Agent::STATUS_REJECTED]);
        $agent->user?->tokens()->delete();
        AgentDeviceToken::where('agent_id', $agent->id)->update(['is_active' => false]);

        AuditLog::record(
            event: 'agent_rejected',
            description: 'Super Admin ['.auth()->user()->name."] rejected agent [{$agent->name}] ({$agent->agent_id}).",
            auditable: $agent,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => Agent::STATUS_REJECTED]
        );

        try {
            $notificationService = app(AgentNotificationService::class);
            $notificationService->notifyAccountStatusEvent($agent, 'rejected');
            if ($agent->parent_agent_id) {
                $notificationService->notifyDownlineEvent($agent, 'rejected');
            }
        } catch (\Throwable $e) {
            Log::warning("Agent reject notification error: {$e->getMessage()}");
        }

        return redirect()->back()
            ->with('success', "Agent '{$agent->name}' ({$agent->agent_id}) has been rejected.");
    }

    /**
     * Ensure a User account exists and is synced for the agent.
     */
    protected function syncAgentUser(Agent $agent, ?string $password = null): User
    {
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], [
            'name' => 'Agent',
            'description' => 'Business and commission member with Member Code, rank, upline/downline hierarchy.',
            'status' => 'active',
        ]);

        $user = $agent->user_id ? User::find($agent->user_id) : null;

        if (! $user && ! empty($agent->email)) {
            $existingByEmail = User::whereRaw('LOWER(email) = ?', [strtolower($agent->email)])->first();
            if ($existingByEmail) {
                throw ValidationException::withMessages([
                    'email' => ['This email address is already registered to another user account.'],
                ]);
            }
        }

        if ($user) {
            $user->loadMissing('roles');
            if (! $agent->isSuperAdmin() && ($user->isAdmin() || $user->isStaff())) {
                throw ValidationException::withMessages([
                    'email' => ['Cannot overwrite an administrative or staff account via Agent management.'],
                ]);
            }

            $userData = [
                'name' => $agent->name,
                'email' => $agent->email,
                'profile_image' => $agent->profile_image,
            ];
            if (! $user->isSuperAdmin()) {
                $userData['branch_id'] = $agent->branch_id;
            }
            if ($password !== null && $password !== '') {
                $userData['password'] = Hash::make($password);
            }
            $user->update($userData);
            if (! $user->isSuperAdmin()) {
                $user->roles()->syncWithoutDetaching([$agentRole->id]);
            }

            if ((int) $agent->user_id !== (int) $user->id) {
                $agent->updateQuietly(['user_id' => $user->id]);
            }

            return $user;
        }

        $newPasswordHash = ($password !== null && $password !== '')
            ? Hash::make($password)
            : ($agent->getAttributes()['password'] ?? Hash::make(PasswordGeneratorService::generate(12)));

        $newUser = User::create([
            'name' => $agent->name,
            'email' => $agent->email,
            'password' => $newPasswordHash,
            'branch_id' => $agent->branch_id,
            'profile_image' => $agent->profile_image,
            'email_verified_at' => now(),
        ]);

        $newUser->roles()->syncWithoutDetaching([$agentRole->id]);

        $agent->updateQuietly(['user_id' => $newUser->id]);

        return $newUser;
    }

    /**
     * Dispatch a cryptographically signed direct login link email to the agent.
     */
    public function sendLoginLink(Agent $agent)
    {
        $this->authorizeBranchAccess($agent->branch_id);
        $this->authorizeNonSuperAdminAgent($agent);

        if (empty($agent->email)) {
            return back()->with('error', "Cannot send login link: Agent '{$agent->name}' does not have an email address configured.");
        }

        try {
            $expiresAt = now()->addMinutes(Agent::MAGIC_LOGIN_EXPIRY_MINUTES);
            $loginLink = $agent->generateLoginLink(Agent::MAGIC_LOGIN_EXPIRY_MINUTES);
            $agent->loadMissing(['branch', 'rank']);

            Mail::to($agent->email)->send(new AgentLoginLinkMail(
                agent: $agent,
                loginLink: $loginLink,
                expiresAt: $expiresAt
            ));

            AuditLog::record(
                event: 'agent_login_link_sent',
                description: 'User ['.auth()->user()->name."] dispatched signed magic login link email to agent [{$agent->name}] ({$agent->email}).",
                auditable: $agent,
                newValues: ['email' => $agent->email, 'expires_at' => $expiresAt->toIso8601String()]
            );

            return back()->with('success', "Agent Portal login link has been sent to {$agent->email} successfully.");
        } catch (\Throwable $e) {
            Log::error("Failed to email agent login link to {$agent->email}: ".$e->getMessage());

            return back()->with('error', "Could not send email to {$agent->email}. Please check mail configuration or copy the link manually.");
        }
    }

    /**
     * Provide a fresh direct login link and details via JSON for modals or dynamic copy buttons.
     */
    public function loginLink(Agent $agent)
    {
        $this->authorizeBranchAccess($agent->branch_id);
        $this->authorizeNonSuperAdminAgent($agent);

        $expiresAt = now()->addMinutes(Agent::MAGIC_LOGIN_EXPIRY_MINUTES);
        $loginLink = $agent->generateLoginLink(Agent::MAGIC_LOGIN_EXPIRY_MINUTES);

        return response()->json([
            'success' => true,
            'agent_id' => $agent->id,
            'agent_code' => $agent->member_code ?? $agent->agent_id,
            'name' => $agent->name,
            'email' => $agent->email,
            'login_link' => $loginLink,
            'expires_at' => $expiresAt->toIso8601String(),
            'send_email_url' => route('admin.agents.send-login-link', $agent),
        ]);
    }

    /**
     * Pending and rejected recruits are verified by the Super Admin only.
     */
    private function authorizeRecruitStatusChange(Agent $agent, string $newStatus): void
    {
        if (in_array($agent->status, ['pending', 'rejected'], true) && $newStatus !== $agent->status) {
            abort_unless((bool) auth()->user()?->isSuperAdmin(), 403, 'Only the Super Admin can verify recruited agents.');
        }
    }
}
