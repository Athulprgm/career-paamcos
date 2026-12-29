<?php

namespace App\Http\Controllers\Api\Agent;

use App\Models\Agent;
use App\Models\AgentProfileChangeRequest;
use App\Models\User;
use App\Services\ProfileImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends BaseAgentApiController
{
    /**
     * Return agent profile including Share Card and approved Share Invoices.
     */
    public function show(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        return response()->json(array_merge(
            $this->formatAgentUser($agent),
            ['share_invoices' => $agent->isPigmiOnly() ? [] : $this->buildShareInvoicesPayload($agent)]
        ));
    }

    /**
     * Dedicated endpoint returning the agent's Share Card and approved Share Invoices.
     */
    public function shareCard(): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $this->ensureFullAgentAccess($agent);

        return response()->json([
            'share_card' => $this->buildShareCardPayload($agent),
            'invoices' => $this->buildShareInvoicesPayload($agent),
        ]);
    }

    /**
     * Update agent profile details: ONLY address is directly editable.
     * Email, mobile number, name, id, profile photo, and operating locality require Superadmin approval.
     */
    public function update(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        if ($request->hasAny(['phone', 'email', 'name', 'profile_image', 'agent_id', 'agent_code', 'member_code', 'place'])) {
            return response()->json([
                'success' => false,
                'message' => 'Directly editing operating locality, email, mobile number, name, ID, or profile photo is not allowed. Operating locality can only be changed by Superadmin. Please submit a profile change request.',
            ], 422);
        }

        $validated = $request->validate([
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        if (array_key_exists('address', $validated)) {
            $agent->address = $validated['address'];
        }

        $agent->save();

        return response()->json($this->formatAgentUser($agent));
    }

    /**
     * Change account password.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $user = auth()->user();

        $newPassword = $request->input('new_password') ?? $request->input('password');
        $newPasswordConfirmation = $request->input('new_password_confirmation') ?? $request->input('password_confirmation');

        $request->merge([
            'new_password' => $newPassword,
            'new_password_confirmation' => $newPasswordConfirmation,
        ]);

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The provided current password does not match our records.'],
            ]);
        }

        $newHashed = Hash::make($validated['new_password']);
        $user->password = $newHashed;
        $user->save();

        $agent->password = $newHashed;
        $agent->save();
        $agent->saveViewablePassword((string) $validated['new_password']);

        // Revoke other active device tokens while keeping the current session alive
        $currentTokenId = $user->currentAccessToken()?->id;
        if ($currentTokenId !== null) {
            $user->tokens()->where('id', '!=', $currentTokenId)->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.',
        ]);
    }

    /**
     * List all profile change requests submitted by this agent.
     */
    public function listRequests(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $requests = AgentProfileChangeRequest::where('agent_id', $agent->id)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $requests,
        ]);
    }

    /**
     * Submit a profile change request to Super Admin for approval.
     */
    public function submitRequest(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();
        $user = auth()->user();

        if ($request->hasAny(['agent_code', 'agent_id', 'member_code'])) {
            return response()->json([
                'success' => false,
                'message' => 'Agent ID / Member Code is a permanent identifier and cannot be changed or requested for change.',
            ], 422);
        }

        $emailAction = $request->input('email_action');
        $emailRules = ['nullable', 'email', 'max:255'];
        if ($emailAction !== 'delete') {
            $emailRules[] = Rule::unique('agents', 'email')
                ->whereNull('deleted_at')
                ->ignore($agent->id);
            $emailRules[] = Rule::unique('users', 'email')
                ->ignore($agent->user_id);
            $emailRules[] = function ($attribute, $value, $fail) use ($agent): void {
                if (empty($value) || strtolower((string) $value) === strtolower((string) $agent->email)) {
                    return;
                }
                $lower = strtolower((string) $value);
                $userExists = User::whereRaw('LOWER(email) = ?', [$lower])
                    ->when($agent->user_id, fn ($q) => $q->where('id', '!=', $agent->user_id))
                    ->exists();
                $agentExists = Agent::whereRaw('LOWER(email) = ?', [$lower])
                    ->whereNull('deleted_at')
                    ->where('id', '!=', $agent->id)
                    ->exists();
                if ($userExists || $agentExists) {
                    $fail('This email address is already registered to another account.');
                }
            };
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => $emailRules,
            'email_action' => ['nullable', 'in:update,delete'],
            'place' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'supporting_link' => ['nullable', 'url:http,https', 'max:1024'],
            'is_urgent' => ['nullable', 'boolean'],
            'profile_image' => ['nullable', 'image', 'max:5120'],
        ]);

        $requestedChanges = [];
        $hasChange = false;

        if (! empty($validated['name']) && $validated['name'] !== $agent->name) {
            $requestedChanges['name'] = [
                'field' => 'Full Name',
                'old' => $agent->name,
                'new' => $validated['name'],
            ];
            $hasChange = true;
        }

        if (! empty($validated['phone']) && $validated['phone'] !== $agent->phone) {
            $requestedChanges['phone'] = [
                'field' => 'Mobile Number',
                'old' => $agent->phone,
                'new' => $validated['phone'],
            ];
            $hasChange = true;
        }

        if (($validated['email_action'] ?? null) === 'delete') {
            $requestedChanges['email'] = [
                'field' => 'Email Address',
                'old' => $agent->email,
                'new' => '[Request Deletion/Removal]',
                'action' => 'delete',
            ];
            $hasChange = true;
        } elseif (! empty($validated['email']) && $validated['email'] !== $agent->email) {
            $requestedChanges['email'] = [
                'field' => 'Email Address',
                'old' => $agent->email,
                'new' => $validated['email'],
                'action' => 'update',
            ];
            $hasChange = true;
        }

        if (! empty($validated['place']) && $validated['place'] !== $agent->place) {
            $requestedChanges['place'] = [
                'field' => 'Operating Locality',
                'old' => $agent->place,
                'new' => $validated['place'],
            ];
            $hasChange = true;
        }

        $imagePath = null;
        if ($request->hasFile('profile_image')) {
            $imagePath = app(ProfileImageService::class)->saveImage(
                $request->file('profile_image'),
                null,
                'agents/requests'
            );
            $requestedChanges['profile_image'] = [
                'field' => 'Profile Photo',
                'old' => $agent->profile_image,
                'new' => $imagePath,
            ];
            $hasChange = true;
        }

        if (! $hasChange) {
            return response()->json([
                'success' => false,
                'message' => 'Please provide at least one modified detail (name, phone, email, place, or profile_image) to submit a change request.',
            ], 422);
        }

        $changeRequest = AgentProfileChangeRequest::create([
            'agent_id' => $agent->id,
            'user_id' => $user->id,
            'name' => $validated['name'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'place' => $validated['place'] ?? null,
            'email' => ($validated['email_action'] ?? null) === 'delete' ? null : ($validated['email'] ?? null),
            'email_action' => $validated['email_action'] ?? null,
            'profile_image' => $imagePath,
            'requested_changes' => $requestedChanges,
            'reason' => $validated['reason'] ?? null,
            'supporting_link' => $validated['supporting_link'] ?? null,
            'is_urgent' => (bool) ($validated['is_urgent'] ?? false),
            'status' => AgentProfileChangeRequest::STATUS_PENDING,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Change Request #{$changeRequest->request_number} has been submitted for Superadmin approval.",
            'data' => $changeRequest,
        ], 201);
    }
}
