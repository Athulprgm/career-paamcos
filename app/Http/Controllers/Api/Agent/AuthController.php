<?php

namespace App\Http\Controllers\Api\Agent;

use App\Models\Agent;
use App\Models\AgentDeviceToken;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\PasswordResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends BaseAgentApiController
{
    /**
     * Authenticate field agent and return Sanctum Bearer token.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
            'fcm_token' => ['nullable', 'string', 'max:4096'],
            'platform' => ['nullable', 'string', 'in:android,ios,web'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $identifier = trim($validated['identifier']);
        $lowerIdentifier = strtolower($identifier);
        $digitsIdentifier = preg_replace('/\D+/', '', $identifier) ?: '';
        $password = $validated['password'];

        $user = null;
        $matchedAgent = null;

        // 1. Locate User by email (case-insensitive)
        $user = User::whereRaw('LOWER(email) = ?', [$lowerIdentifier])->first();

        // 2. Locate Agent by agent_id, member_code, email (case-insensitive), or phone
        $matchedAgent = Agent::where(function ($query) use ($lowerIdentifier, $identifier, $digitsIdentifier): void {
            $query->whereRaw('LOWER(agent_id) = ?', [$lowerIdentifier])
                ->orWhereRaw('LOWER(member_code) = ?', [$lowerIdentifier])
                ->orWhereRaw('LOWER(email) = ?', [$lowerIdentifier])
                ->orWhere('phone', $identifier);

            if (strlen($digitsIdentifier) >= 7 && ! str_contains($identifier, '@')) {
                $query->orWhere('phone', $digitsIdentifier);
            }
        })->first();

        if ($matchedAgent) {
            if (! $user) {
                $user = $matchedAgent->user ?? (! empty($matchedAgent->email)
                    ? User::whereRaw('LOWER(email) = ?', [strtolower($matchedAgent->email)])->first()
                    : null);
            }
        }

        // The identifier can match one person's email and another's agent record. The password is
        // checked against the user, so only that user's own agent profile may be returned.
        if ($user && $matchedAgent) {
            $belongsToUser = $matchedAgent->user_id
                ? (int) $matchedAgent->user_id === (int) $user->id
                : strcasecmp((string) $matchedAgent->email, (string) $user->email) === 0;

            if (! $belongsToUser) {
                $matchedAgent = null;
            }
        }

        if ($user && ! $matchedAgent) {
            $matchedAgent = $user->agentProfile;
        }

        // 3. Password Verification (never let stale profile hashes overwrite an active user password)
        $passwordMatches = false;

        if ($user) {
            if (! empty($user->password) && (password_verify($password, $user->password) || Hash::check($password, $user->password))) {
                $passwordMatches = true;
                if (Hash::needsRehash($user->password)) {
                    $user->update(['password' => Hash::make($password)]);
                }
            } elseif (empty($user->password) && $matchedAgent && ! empty($matchedAgent->password) && (password_verify($password, $matchedAgent->password) || Hash::check($password, $matchedAgent->password))) {
                $passwordMatches = true;
                $user->update(['password' => Hash::make($password)]);
            } elseif (empty($user->password) && $user->agentProfile && ! empty($user->agentProfile->password) && (password_verify($password, $user->agentProfile->password) || Hash::check($password, $user->agentProfile->password))) {
                $passwordMatches = true;
                $user->update(['password' => Hash::make($password)]);
            }
        } elseif ($matchedAgent && ! empty($matchedAgent->password) && (password_verify($password, $matchedAgent->password) || Hash::check($password, $matchedAgent->password))) {
            // If Agent exists in database without User row, find or create User account
            $agentEmail = ! empty($matchedAgent->email)
                ? strtolower(trim((string) $matchedAgent->email))
                : strtolower(trim((string) ($matchedAgent->agent_id ?: 'agent-'.$matchedAgent->id))).'@pigmi.local';

            $user = User::whereRaw('LOWER(email) = ?', [$agentEmail])->first();
            if (! $user) {
                $user = User::create([
                    'name' => $matchedAgent->name,
                    'email' => $agentEmail,
                    'password' => Hash::make($password),
                    'branch_id' => $matchedAgent->branch_id,
                    'profile_image' => $matchedAgent->profile_image,
                    'email_verified_at' => now(),
                ]);
            }
            if ($user) {
                $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
                $user->roles()->syncWithoutDetaching([$agentRole->id]);
                $passwordMatches = true;
                $matchedAgent->updateQuietly(['user_id' => $user->id]);
            }
        }

        if (! $passwordMatches || ! $user) {
            throw ValidationException::withMessages([
                'identifier' => ['Invalid credentials provided. Please check your Agent ID / Email and password.'],
            ]);
        }

        if ($matchedAgent && ! $matchedAgent->user_id) {
            $matchedAgent->updateQuietly(['user_id' => $user->id]);
        }

        // 2. Fetch linked Agent profile
        $agent = $matchedAgent ?? $user->agentProfile;
        if (! $agent) {
            return response()->json([
                'status' => 'inactive',
                'message' => 'Unauthorized: This login is not registered as a field agent.',
            ], 403);
        }

        // 3. Status gate check
        $status = strtolower((string) ($agent->status ?? 'inactive'));
        if ($status !== Agent::STATUS_ACTIVE && $status !== 'active') {
            return response()->json([
                'status' => $status,
                'message' => "Your agent account status is currently '".ucfirst($status)."'.",
                'rejection_reason' => $agent->rejection_reason ?? null,
            ], 403);
        }

        // 4. Generate Sanctum token
        $agent->saveViewablePassword($password);
        $token = $user->createToken('pristine-agent-app')->plainTextToken;

        if (! empty($validated['fcm_token'])) {
            $fcmToken = trim($validated['fcm_token']);
            AgentDeviceToken::updateOrCreate(
                ['token_hash' => hash('sha256', $fcmToken)],
                [
                    'agent_id' => $agent->id,
                    'user_id' => $user->id,
                    'token' => $fcmToken,
                    'platform' => $validated['platform'] ?? 'android',
                    'device_name' => $validated['device_name'] ?? null,
                    'is_active' => true,
                    'last_used_at' => now(),
                ]
            );
        }

        return response()->json([
            'token' => $token,
            'agent' => $this->formatAgentUser($agent),
        ]);
    }

    /**
     * Return authenticated agent profile.
     */
    public function me(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent(requireActive: false);

        return response()->json([
            'agent' => $this->formatAgentUser($agent),
        ]);
    }

    /**
     * Revoke current mobile device token.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            if ($request->filled('fcm_token')) {
                $tokenHash = hash('sha256', trim((string) $request->input('fcm_token')));
                AgentDeviceToken::where('user_id', $user->id)
                    ->where('token_hash', $tokenHash)
                    ->delete();
            }
            $user->currentAccessToken()?->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    /**
     * Send a password reset link to the agent's registered email address.
     */
    public function forgotPassword(Request $request, PasswordResetService $passwordResetService): JsonResponse
    {
        $input = trim((string) ($request->input('email') ?? $request->input('identifier') ?? $request->input('login', '')));

        if ($input === '') {
            throw ValidationException::withMessages([
                'email' => ['Please enter your registered email address or Agent ID.'],
            ]);
        }

        if (str_contains($input, '@') && filter_var($input, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages([
                'email' => ['Please enter a valid email address.'],
            ]);
        }

        $resolved = $passwordResetService->resolveAgentUserForIdentifier($input);

        if ($resolved['missing_email']) {
            throw ValidationException::withMessages([
                'email' => ['No registered email address is linked to this agent account. Please contact your branch administrator.'],
            ]);
        }

        if ($resolved['user'] instanceof User) {
            try {
                $passwordResetService->sendResetLink(
                    user: $resolved['user'],
                    identifier: $input,
                    portal: 'agent',
                    auditableAgent: $resolved['agent'],
                );
            } catch (\Throwable $e) {
                report($e);

                return response()->json([
                    'success' => false,
                    'message' => 'Unable to send password reset email at this moment. Please try again later.',
                ], 500);
            }
        } else {
            AuditLog::record(
                event: 'password_reset_requested_unknown',
                description: "Mobile API password reset requested for unrecognized identifier [{$input}]."
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'If an agent account matches that email or Agent ID, we have sent a password reset link to its registered email address. Please check your inbox.',
        ]);
    }

    /**
     * Complete a password reset via API using token, email, and new password.
     */
    public function resetPassword(Request $request, PasswordResetService $passwordResetService): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = strtolower(trim((string) $validated['email']));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user || $user->isSuperAdmin() || (! $user->isAgent() && ! $user->agentProfile)) {
            throw ValidationException::withMessages([
                'email' => ['This password reset link is invalid or has expired. Please request a new link.'],
            ]);
        }

        if (! $passwordResetService->resetPassword($user, (string) $validated['token'], (string) $validated['password'])) {
            throw ValidationException::withMessages([
                'email' => ['This password reset link is invalid or has expired. Please request a new link.'],
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your password has been reset successfully. You can now log in with your new password.',
        ]);
    }
}
