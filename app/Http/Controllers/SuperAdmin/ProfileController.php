<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentProfileChangeRequest;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Services\ProfileImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function show()
    {
        $user = Auth::user();
        if ($user) {
            $user->loadMissing([
                'roles',
                'branch',
                'agentProfile.rank',
                'agentProfile.parentAgent',
                'agentProfile.reportingStaff',
                'staffProfile.position',
            ]);
        }

        $changeRequests = collect();
        $shareAccount = null;
        $approvedShareInvoices = collect();
        $pendingShareCount = 0;

        if ($user && $user->isAgent() && $user->agentProfile) {
            $changeRequests = AgentProfileChangeRequest::where('agent_id', $user->agentProfile->id)
                ->latest()
                ->get();

            $shareAccount = ShareAccount::where('agent_id', $user->agentProfile->id)->first();
            $approvedShareInvoices = ShareTransaction::with(['shareAccount', 'branch', 'approver'])
                ->where('agent_id', $user->agentProfile->id)
                ->where('status', ShareTransaction::STATUS_APPROVED)
                ->latest('approved_at')
                ->latest('id')
                ->get();
            $pendingShareCount = ShareTransaction::where('agent_id', $user->agentProfile->id)
                ->whereIn('status', [ShareTransaction::STATUS_PENDING_VERIFICATION, ShareTransaction::STATUS_VERIFIED])
                ->count();
        }

        return view('superadmin.profile.show', [
            'user' => $user,
            'changeRequests' => $changeRequests,
            'shareAccount' => $shareAccount,
            'approvedShareInvoices' => $approvedShareInvoices,
            'pendingShareCount' => $pendingShareCount,
        ]);
    }

    public function update(Request $request, ProfileImageService $profileImageService)
    {
        $user = Auth::user();

        // Agents are prohibited from directly modifying Email, Phone, Name, ID, Profile Photo, or Operating Locality (place).
        // Operating Locality can only be changed by Super Admin.
        // Directly editable by agent: Address only.
        if ($user->isAgent() && ! $user->isSuperAdmin()) {
            if ($request->hasAny(['name', 'email', 'phone', 'agent_id', 'place', 'profile_image_file', 'remove_profile_image']) ||
                ($request->filled('profile_image') && str_starts_with($request->input('profile_image'), 'data:image/'))) {
                return back()->withErrors([
                    'protected_fields' => 'Directly editing Operating Locality, Name, Email, Mobile Number, Agent ID, or Profile Photo is not permitted for agents. Operating Locality can only be changed by Super Admin.',
                ])->withInput();
            }

            $validated = $request->validate([
                'address' => ['nullable', 'string', 'max:500'],
            ]);

            if ($user->agentProfile) {
                $user->agentProfile->update([
                    'address' => $validated['address'] ?? null,
                ]);
            }

            return redirect()->route('superadmin.profile')
                ->with('success', 'Profile address updated successfully.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
            'profile_image' => ['nullable', 'string'],
            'profile_image_file' => ['nullable', 'image', 'max:5120'],
            'remove_profile_image' => ['nullable'],
        ]);

        $profileImagePath = $user->profile_image;

        if ($request->boolean('remove_profile_image')) {
            if ($user->profile_image && ! str_contains($user->profile_image, 'logo')) {
                $profileImageService->deleteImage($user->profile_image);
            }
            $profileImagePath = $user->isSuperAdmin() ? 'logo.png' : null;
        } elseif ($request->hasFile('profile_image_file')) {
            $oldImage = ($user->profile_image && ! str_contains($user->profile_image, 'logo')) ? $user->profile_image : null;
            $profileImagePath = $profileImageService->saveImage($request->file('profile_image_file'), $oldImage, 'profiles');
        } elseif ($request->filled('profile_image') && str_starts_with($request->input('profile_image'), 'data:image/')) {
            $oldImage = ($user->profile_image && ! str_contains($user->profile_image, 'logo')) ? $user->profile_image : null;
            $profileImagePath = $profileImageService->saveImage($request->input('profile_image'), $oldImage, 'profiles');
        }

        $validated['profile_image'] = $profileImagePath;
        unset($validated['profile_image_file'], $validated['remove_profile_image']);

        $user->update($validated);

        if ($user->agentProfile) {
            $user->agentProfile->update([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'branch_id' => null,
                'profile_image' => $profileImagePath,
            ]);
        }

        if ($user->staffProfile) {
            $user->staffProfile->update([
                'name' => $validated['name'],
                'email' => $validated['email'],
            ]);
        }

        return redirect()->route('superadmin.profile')
            ->with('success', 'Profile updated successfully.');
    }

    /**
     * Submit an agent profile change request to Super Admin.
     */
    public function requestProfileChange(Request $request, ProfileImageService $profileImageService)
    {
        $user = Auth::user();
        if (! $user->isAgent() || ! $user->agentProfile) {
            return back()->with('error', 'Only active agent accounts can submit profile change requests.');
        }

        $agent = $user->agentProfile;

        $emailRules = ['nullable', 'email', 'max:255'];
        if ($request->input('email_action') !== 'delete' && $request->filled('email')) {
            $emailRules[] = Rule::unique('users', 'email')->ignore($user->id);
            $emailRules[] = Agent::uniqueEmailValidationRule($agent->id);
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => $emailRules,
            'email_action' => ['nullable', 'in:update,delete'],
            'place' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'supporting_link' => ['nullable', 'url:http,https', 'max:1024'],
            'is_urgent' => ['nullable'],
            'profile_image' => ['nullable', 'string'],
            'profile_image_file' => ['nullable', 'image', 'max:5120'],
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
        if ($request->hasFile('profile_image_file')) {
            $imagePath = $profileImageService->saveImage($request->file('profile_image_file'), null, 'agents/requests');
        } elseif ($request->filled('profile_image') && str_starts_with($request->input('profile_image'), 'data:image/')) {
            $imagePath = $profileImageService->saveImage($request->input('profile_image'), null, 'agents/requests');
        }

        if ($imagePath) {
            $requestedChanges['profile_image'] = [
                'field' => 'Profile Photo',
                'old' => $agent->profile_image,
                'new' => $imagePath,
            ];
            $hasChange = true;
        }

        if (! $hasChange) {
            return back()->withErrors([
                'request_error' => 'Please provide at least one modified detail (Name, Mobile Number, Email, Agent ID, or Profile Photo) to submit a change request.',
            ])->withInput();
        }

        $changeRequest = AgentProfileChangeRequest::create([
            'agent_id' => $agent->id,
            'user_id' => $user->id,
            'name' => $validated['name'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => ($validated['email_action'] ?? null) === 'delete' ? null : ($validated['email'] ?? null),
            'email_action' => $validated['email_action'] ?? null,
            'place' => $validated['place'] ?? null,
            'profile_image' => $imagePath,
            'requested_changes' => $requestedChanges,
            'reason' => $validated['reason'] ?? null,
            'supporting_link' => $validated['supporting_link'] ?? null,
            'is_urgent' => $request->boolean('is_urgent'),
            'status' => AgentProfileChangeRequest::STATUS_PENDING,
        ]);

        return redirect()->route('superadmin.profile')
            ->with('success', "Change Request #{$changeRequest->request_number} has been submitted to Superadmin for review.");
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = Auth::user();

        if (! password_verify($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }

        $newHashedPassword = Hash::make($request->password);
        $user->update(['password' => $newHashedPassword]);

        if ($user->agentProfile) {
            $user->agentProfile->update(['password' => $newHashedPassword]);
            $user->agentProfile->saveViewablePassword((string) $request->password);
        }

        return redirect()->route('superadmin.profile')
            ->with('success', 'Password changed successfully.');
    }
}
