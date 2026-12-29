<?php

namespace App\Http\Controllers\Api\Agent;

use App\Mail\AccountWelcomeMail;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Deposit;
use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use App\Services\AgentNotificationService;
use App\Services\NumberingService;
use App\Services\PasswordGeneratorService;
use App\Services\ProfileImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class DownlineController extends BaseAgentApiController
{
    /**
     * List direct, indirect, or all downline agents in the authenticated agent's tree.
     */
    public function index(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $scope = strtolower(trim((string) $request->input('scope', 'direct')));
        if (! in_array($scope, ['direct', 'indirect', 'all'], true)) {
            $scope = 'direct';
        }

        $tree = $this->resolveDownlineTree((int) $agent->id);
        $depthMap = $tree['depth_map'];
        $directIds = $tree['direct_ids'];
        $indirectIds = $tree['indirect_ids'];
        $allIds = $tree['all_ids'];

        $targetIds = match ($scope) {
            'indirect' => $indirectIds,
            'all' => $allIds,
            default => $directIds,
        };

        $query = Agent::whereIn('id', empty($targetIds) ? [0] : $targetIds)
            ->with(['rank', 'branch'])
            ->withCount([
                'leads',
                'leads as converted_leads_count' => fn ($q) => $q->where('status', Lead::STATUS_CONVERTED),
                'downlineAgents',
            ])
            ->withSum('deposits', 'amount');

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('agent_id', 'like', "%{$term}%")
                    ->orWhere('member_code', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%");
            });
        }

        if ($request->filled('status')) {
            $status = (string) $request->input('status');
            if ($status === 'inactive') {
                $query->whereIn('status', [Agent::STATUS_INACTIVE, Agent::STATUS_REJECTED]);
            } else {
                $query->where('status', $status);
            }
        }

        $perPage = max(1, min(50, (int) $request->get('per_page', 20)));
        $paginator = $query->latest('joining_date')->paginate($perPage);

        $parentIds = $paginator->getCollection()->pluck('parent_agent_id')->filter()->unique()->all();
        $sponsorMap = ! empty($parentIds)
            ? Agent::whereIn('id', $parentIds)
                ->get(['id', 'name', 'agent_id', 'member_code'])
                ->mapWithKeys(fn (Agent $a): array => [
                    (int) $a->id => [
                        'id' => (int) $a->id,
                        'name' => (string) $a->name,
                        'agent_id' => (string) ($a->agent_id ?? $a->member_code ?? ''),
                    ],
                ])
                ->all()
            : [];

        // Team stats across direct downlines + tree counts
        $statsIds = empty($allIds) ? [0] : $allIds;
        $statusCounts = Agent::whereIn('id', $statsIds)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $totalTeamLeads = ! empty($allIds) ? Lead::whereIn('agent_id', $allIds)->count() : 0;
        $totalTeamCollection = ! empty($allIds) ? (float) Deposit::whereIn('agent_id', $allIds)->sum('amount') : 0.0;

        return response()->json([
            'scope' => $scope,
            'kpis' => [
                'total_downlines' => count($allIds),
                'direct_count' => count($directIds),
                'indirect_count' => count($indirectIds),
                'active_count' => (int) ($statusCounts[Agent::STATUS_ACTIVE] ?? 0),
                'pending_count' => (int) ($statusCounts[Agent::STATUS_PENDING] ?? 0),
                'inactive_count' => (int) ($statusCounts[Agent::STATUS_INACTIVE] ?? 0),
                'rejected_count' => (int) ($statusCounts[Agent::STATUS_REJECTED] ?? 0),
                'total_team_leads' => (int) $totalTeamLeads,
                'total_team_collection' => (float) $totalTeamCollection,
            ],
            'data' => $paginator->getCollection()
                ->map(fn (Agent $d) => $this->formatDownline($d, $depthMap[(int) $d->id] ?? 1, $sponsorMap))
                ->values()
                ->all(),
            'meta' => $this->formatPaginationMeta($paginator),
        ]);
    }

    /**
     * Resolve full downline tree using cycle-safe BFS traversal on parent_agent_id.
     *
     * @return array{direct_ids: array<int, int>, indirect_ids: array<int, int>, all_ids: array<int, int>, depth_map: array<int, int>}
     */
    protected function resolveDownlineTree(int $rootAgentId, int $maxDepth = 10): array
    {
        $directIds = [];
        $indirectIds = [];
        $allIds = [];
        $depthMap = [];
        $visited = [$rootAgentId => true];
        $frontier = [$rootAgentId];

        for ($depth = 1; $depth <= $maxDepth && ! empty($frontier); $depth++) {
            $children = Agent::whereIn('parent_agent_id', $frontier)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $nextFrontier = [];
            foreach ($children as $childId) {
                if (isset($visited[$childId])) {
                    continue;
                }
                $visited[$childId] = true;
                $depthMap[$childId] = $depth;
                $allIds[] = $childId;
                $nextFrontier[] = $childId;
                if ($depth === 1) {
                    $directIds[] = $childId;
                } else {
                    $indirectIds[] = $childId;
                }
            }
            $frontier = $nextFrontier;
        }

        return [
            'direct_ids' => $directIds,
            'indirect_ids' => $indirectIds,
            'all_ids' => $allIds,
            'depth_map' => $depthMap,
        ];
    }

    /**
     * Preview next agent code/ID.
     */
    public function nextId(Request $request): JsonResponse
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

    /**
     * Recruit / add a new downline agent under the current agent.
     */
    public function recruit(Request $request): JsonResponse
    {
        $currentAgent = $this->getAuthenticatedAgent();
        $currentAgent->load('rank');

        // A recruiting agent can ONLY add same position or down priority (lower position) agents
        $currentAgentRank = $currentAgent->rank;
        $maxAllowedLevel = $currentAgentRank ? (int) ($currentAgentRank->level ?? $currentAgentRank->sort_order ?? 1) : 1;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'agent_id' => array_merge(['nullable', 'string', 'max:50'], Agent::uniqueCodeValidationRules()),
            'email' => ['required', 'email', 'max:255', Agent::uniqueEmailValidationRule(), 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:6'],
            'rank_id' => [
                'nullable',
                'integer',
                'exists:ranks,id',
                function ($attribute, $value, $fail) use ($maxAllowedLevel, $currentAgentRank) {
                    if ($value) {
                        $targetRank = AgentRank::find($value);
                        if ($targetRank && (int) ($targetRank->level ?? $targetRank->sort_order ?? 1) > $maxAllowedLevel) {
                            $rankLabel = $currentAgentRank ? "{$currentAgentRank->name} (Level {$currentAgentRank->level})" : "Level {$maxAllowedLevel}";
                            $fail("You can only assign an agent to your same position or a down-priority position (Level {$maxAllowedLevel} or lower). Ranks higher than {$rankLabel} are restricted.");
                        }
                    }
                },
            ],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'place' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'joining_date' => ['nullable', 'date'],
            'send_welcome_email' => ['nullable', 'boolean'],
            'profile_image' => ['nullable', 'image', 'max:5120'],
        ]);

        $joiningDate = ! empty($validated['joining_date']) ? $validated['joining_date'] : now()->toDateString();

        $agentId = ! empty($validated['agent_id'])
            ? trim($validated['agent_id'])
            : app(NumberingService::class)->generateAgentId($validated['name'], $joiningDate);

        if (! empty($validated['agent_id'])) {
            app(NumberingService::class)->recordUsage('agent', $agentId);
        }

        $rawPassword = ! empty($validated['password'])
            ? $validated['password']
            : app(PasswordGeneratorService::class)->generate();

        $rankId = ! empty($validated['rank_id'])
            ? (int) $validated['rank_id']
            : AgentRank::active()->where('level', '<=', $maxAllowedLevel)->orderBy('level', 'asc')->value('id');

        $assignedBranchId = ! empty($validated['branch_id'])
            ? (int) $validated['branch_id']
            : ($currentAgent->branch_id ? (int) $currentAgent->branch_id : null);

        $profileImagePath = null;
        if ($request->hasFile('profile_image')) {
            $profileImagePath = app(ProfileImageService::class)->saveImage(
                $request->file('profile_image'),
                null,
                'agents'
            );
        }

        $newAgent = DB::transaction(function () use ($validated, $agentId, $rawPassword, $rankId, $currentAgent, $joiningDate, $profileImagePath, $assignedBranchId) {
            $agent = Agent::create([
                'name' => $validated['name'],
                'agent_id' => $agentId,
                'member_code' => $agentId,
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'place' => $validated['place'] ?? null,
                'address' => $validated['address'] ?? null,
                'password' => Hash::make($rawPassword),
                'branch_id' => $assignedBranchId,
                'rank_id' => $rankId,
                'parent_agent_id' => $currentAgent->id,
                'reporting_staff_id' => $currentAgent->reporting_staff_id,
                'joining_date' => $joiningDate,
                'status' => Agent::STATUS_PENDING,
                'profile_image' => $profileImagePath,
            ]);

            // Create/link User account
            $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent']);
            $newUser = User::create([
                'name' => $agent->name,
                'email' => $agent->email,
                'password' => Hash::make($rawPassword),
                'branch_id' => $agent->branch_id,
                'profile_image' => $agent->profile_image,
                'email_verified_at' => now(),
            ]);
            $newUser->roles()->syncWithoutDetaching([$agentRole->id]);
            $agent->updateQuietly(['user_id' => $newUser->id]);
            $agent->saveViewablePassword($rawPassword);

            return $agent;
        });

        try {
            app(AgentNotificationService::class)->notifyDownlineEvent($newAgent, 'recruited');
        } catch (\Throwable $e) {
            Log::warning("API downline recruit notification error: {$e->getMessage()}");
        }

        if ($request->boolean('send_welcome_email', true) && ! empty($newAgent->email)) {
            try {
                $newAgent->loadMissing(['branch', 'rank']);
                Mail::to($newAgent->email)->send(new AccountWelcomeMail(
                    recipientName: $newAgent->name,
                    accountType: 'Agent (Pending Verification)',
                    loginEmail: $newAgent->email,
                    rawPassword: $rawPassword,
                    loginUrl: route('agent.login'),
                    identifier: $newAgent->agent_id,
                    branchName: $newAgent->branch?->name,
                    roleOrRank: $newAgent->rank?->name,
                    customMessage: "You were registered as a team agent by {$currentAgent->name}. Your account is undergoing Super Admin verification and acceptance."
                ));
            } catch (\Throwable $e) {
                Log::warning("API downline welcome email error [{$newAgent->email}]: {$e->getMessage()}");
            }
        }

        $newAgent->loadCount([
            'leads',
            'leads as converted_leads_count' => fn ($q) => $q->where('status', Lead::STATUS_CONVERTED),
        ])->loadSum('deposits', 'amount');

        return response()->json($this->formatDownline($newAgent, 1, [
            (int) $currentAgent->id => [
                'id' => (int) $currentAgent->id,
                'name' => (string) $currentAgent->name,
                'agent_id' => (string) ($currentAgent->agent_id ?? $currentAgent->member_code ?? ''),
            ],
        ]), 201);
    }

    /**
     * View downline agent profile (direct or indirect within the authenticated agent's tree).
     */
    public function show($id): JsonResponse
    {
        $currentAgent = $this->getAuthenticatedAgent();
        $tree = $this->resolveDownlineTree((int) $currentAgent->id);
        $targetId = (int) $id;

        if (! isset($tree['depth_map'][$targetId])) {
            abort(404, 'Downline agent not found in your network.');
        }

        $downline = Agent::with(['rank', 'branch', 'parentAgent:id,name,agent_id,member_code'])
            ->withCount([
                'leads',
                'leads as converted_leads_count' => fn ($q) => $q->where('status', Lead::STATUS_CONVERTED),
            ])
            ->withSum('deposits', 'amount')
            ->findOrFail($targetId);

        $sponsorMap = $downline->parentAgent ? [
            (int) $downline->parentAgent->id => [
                'id' => (int) $downline->parentAgent->id,
                'name' => (string) $downline->parentAgent->name,
                'agent_id' => (string) ($downline->parentAgent->agent_id ?? $downline->parentAgent->member_code ?? ''),
            ],
        ] : [];

        return response()->json($this->formatDownline($downline, $tree['depth_map'][$targetId], $sponsorMap));
    }
}
