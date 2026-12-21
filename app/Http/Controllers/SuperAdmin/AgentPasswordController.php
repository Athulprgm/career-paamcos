<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Mail\AccountWelcomeMail;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\PasswordGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class AgentPasswordController extends Controller
{
    /**
     * Display a searchable directory of all agents and their recoverable login credentials (Super Admin only).
     */
    public function index(Request $request): View
    {
        $this->authorizeSuperAdmin($request);

        $query = Agent::excludeSuperAdmin()
            ->with(['branch', 'rank', 'pigmiSetting', 'user.roles']);

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        if ($request->filled('type')) {
            $type = (string) $request->input('type');
            if ($type === 'normal') {
                $query->normalAgents();
            } elseif ($type === 'pigmi_only') {
                $query->collectionAgents();
            } elseif ($type === 'dual') {
                $query->whereHas('pigmiSetting', function ($q): void {
                    $q->where('is_pigmi_only', false);
                });
            } elseif ($type === 'pigmi') {
                $query->pigmiConfigured();
            }
        }

        if ($request->filled('branch_id')) {
            $branchFilter = (string) $request->input('branch_id');
            if ($branchFilter === 'free' || $branchFilter === 'none') {
                $query->whereNull('branch_id');
            } else {
                $query->where('branch_id', (int) $branchFilter);
            }
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('password_status')) {
            $pwdStatus = (string) $request->input('password_status');
            if ($pwdStatus === 'available') {
                $query->whereNotNull('encrypted_password')
                    ->where('encrypted_password', '!=', '');
            } elseif ($pwdStatus === 'missing') {
                $query->where(function ($q): void {
                    $q->whereNull('encrypted_password')
                        ->orWhere('encrypted_password', '');
                });
            }
        }

        $agents = $query->orderBy('name')->paginate(20)->withQueryString();

        $baseStatsQuery = Agent::excludeSuperAdmin();
        $totalCount = (clone $baseStatsQuery)->count();
        $availableCount = (clone $baseStatsQuery)
            ->whereNotNull('encrypted_password')
            ->where('encrypted_password', '!=', '')
            ->count();
        $missingCount = max(0, $totalCount - $availableCount);
        $activeCount = (clone $baseStatsQuery)->where('status', Agent::STATUS_ACTIVE)->count();

        $branches = Branch::active()->orderBy('name')->get();

        return view('superadmin.agent-passwords.index', compact(
            'agents',
            'branches',
            'totalCount',
            'availableCount',
            'missingCount',
            'activeCount'
        ));
    }

    /**
     * Decrypt and return a single agent's stored password (Super Admin only).
     */
    public function reveal(Request $request, Agent $agent): JsonResponse
    {
        $actor = $this->authorizeSuperAdmin($request);
        $agent->loadMissing('user.roles');

        if ($agent->isSuperAdmin()) {
            abort(403, 'Super Admin profile credentials cannot be revealed from Agent Passwords.');
        }

        $password = $agent->getViewablePassword();

        AuditLog::record(
            event: 'agent_password_viewed',
            description: "Super Admin [{$actor->name}] viewed login password for agent [{$agent->name}] ({$agent->agent_id}).",
            auditable: $agent,
            user: $actor
        );

        return response()->json([
            'success' => true,
            'agent_id' => $agent->id,
            'has_password' => $password !== null,
            'password' => $password,
            'message' => $password !== null
                ? 'Password retrieved successfully.'
                : 'No stored password captured yet. It will be captured automatically when the agent logs in, or you can set/reset it now.',
        ]);
    }

    /**
     * Decrypt and return passwords for the requested (or all non-super-admin) agents (Super Admin only).
     */
    public function revealAll(Request $request): JsonResponse
    {
        $actor = $this->authorizeSuperAdmin($request);

        $validated = $request->validate([
            'agent_ids' => ['nullable', 'array', 'max:200'],
            'agent_ids.*' => ['integer'],
        ]);

        $query = Agent::excludeSuperAdmin()->with('user.roles');

        if (! empty($validated['agent_ids'])) {
            $query->whereIn('id', $validated['agent_ids']);
        } else {
            $query->whereNotNull('encrypted_password')
                ->where('encrypted_password', '!=', '');
        }

        $agents = $query->get();
        $passwords = [];
        $revealedCount = 0;

        foreach ($agents as $agent) {
            if ($agent->isSuperAdmin()) {
                continue;
            }

            $pwd = $agent->getViewablePassword();
            $passwords[(string) $agent->id] = [
                'has_password' => $pwd !== null,
                'password' => $pwd,
            ];

            if ($pwd !== null) {
                $revealedCount++;
            }
        }

        AuditLog::record(
            event: 'agent_passwords_bulk_viewed',
            description: "Super Admin [{$actor->name}] revealed passwords for {$revealedCount} agent(s).",
            user: $actor,
            newValues: ['agent_count' => $revealedCount]
        );

        return response()->json([
            'success' => true,
            'passwords' => $passwords,
            'revealed_count' => $revealedCount,
        ]);
    }

    /**
     * Set or reset an agent's password and store the encrypted recoverable copy (Super Admin only).
     */
    public function reset(Request $request, Agent $agent): JsonResponse|RedirectResponse
    {
        $actor = $this->authorizeSuperAdmin($request);
        $agent->loadMissing(['user.roles', 'branch', 'rank']);

        if ($agent->isSuperAdmin()) {
            abort(403, 'Super Admin password cannot be reset via Agent Passwords.');
        }

        $validated = $request->validate([
            'password' => ['nullable', 'string', 'min:6', 'max:64'],
            'send_welcome_email' => ['nullable', 'boolean'],
        ]);

        $rawPassword = ! empty($validated['password'])
            ? (string) $validated['password']
            : PasswordGeneratorService::generate(10);

        DB::transaction(function () use ($agent, $rawPassword, $actor): void {
            $hashed = Hash::make($rawPassword);
            $agent->update(['password' => $hashed]);

            $this->syncAgentUserPassword($agent, $hashed);
            $agent->saveViewablePassword($rawPassword);

            AuditLog::record(
                event: 'agent_password_reset',
                description: "Super Admin [{$actor->name}] set/reset login password for agent [{$agent->name}] ({$agent->agent_id}).",
                auditable: $agent,
                user: $actor
            );
        });

        $emailDispatched = false;
        if ($request->boolean('send_welcome_email') && ! empty($agent->email)) {
            try {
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
                    customMessage: 'Your agent portal login password has been updated by Central Administration.',
                    magicLoginUrl: $loginLink
                ));
                $emailDispatched = true;
            } catch (\Throwable $e) {
                Log::warning("Could not dispatch agent password reset email to [{$agent->email}]: ".$e->getMessage());
            }
        }

        $message = "Password updated for agent '{$agent->name}' ({$agent->agent_id}).";
        if ($emailDispatched) {
            $message .= " Credentials email sent to {$agent->email}.";
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'agent_id' => $agent->id,
                'password' => $rawPassword,
                'email_dispatched' => $emailDispatched,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Ensure the current authenticated user is a Super Admin.
     */
    protected function authorizeSuperAdmin(Request $request): User
    {
        $user = $request->user();
        if (! $user || ! $user->isSuperAdmin()) {
            abort(403, 'Access denied. Super Admin privileges required.');
        }

        return $user;
    }

    /**
     * Synchronize the hashed password on the agent's linked User account (creating one if absent).
     */
    protected function syncAgentUserPassword(Agent $agent, string $hashedPassword): void
    {
        $agentRole = Role::firstOrCreate(['slug' => 'agent'], [
            'name' => 'Agent',
            'description' => 'Business and commission member with Member Code, rank, upline/downline hierarchy.',
            'status' => 'active',
        ]);

        $user = $agent->user_id ? User::find($agent->user_id) : null;

        if (! $user && ! empty($agent->email)) {
            $user = User::whereRaw('LOWER(email) = ?', [strtolower($agent->email)])->first();
        }

        if ($user) {
            $user->update(['password' => $hashedPassword]);
            $user->roles()->syncWithoutDetaching([$agentRole->id]);

            if ((int) $agent->user_id !== (int) $user->id) {
                $agent->updateQuietly(['user_id' => $user->id]);
            }

            return;
        }

        if (empty($agent->email)) {
            return;
        }

        $newUser = User::create([
            'name' => $agent->name,
            'email' => $agent->email,
            'password' => $hashedPassword,
            'branch_id' => $agent->branch_id,
            'profile_image' => $agent->profile_image,
            'email_verified_at' => now(),
        ]);

        $newUser->roles()->syncWithoutDetaching([$agentRole->id]);
        $agent->updateQuietly(['user_id' => $newUser->id]);
    }
}
