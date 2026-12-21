<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Setting;
use App\Models\User;
use App\Services\PasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    /**
     * Display the form to request a password reset link.
     */
    public function create(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user->isSuperAdmin()) {
                return redirect()->route('superadmin.dashboard');
            }
            if ($user->isBranchAdmin()) {
                return redirect()->route('branch-admin.dashboard');
            }
            if ($user->isAgent()) {
                return redirect()->route('agent.dashboard');
            }
            if ($user->isStaff()) {
                return redirect()->route('staff.dashboard');
            }
        }

        return view('superadmin.auth.forgot-password', array_merge(
            $this->resolveSocietyBranding(),
            [
                'portal' => $this->normalizePortal($request->query('portal')),
                'branchCode' => $this->normalizeBranchCode($request->query('branch')),
            ]
        ));
    }

    /**
     * Send a reset link to the given user via email.
     */
    public function store(Request $request, PasswordResetService $passwordResetService): RedirectResponse
    {
        $input = trim((string) ($request->input('email') ?? $request->input('login', '')));
        $portal = $this->normalizePortal($request->input('portal'));
        $branchCode = $this->normalizeBranchCode($request->input('branch'));

        if ($input === '') {
            return back()
                ->withInput()
                ->withErrors(['email' => 'Please provide your registered email address or account ID.']);
        }

        $user = $passwordResetService->resolvePortalUserForIdentifier($input);

        if ($user && $passwordResetService->isDeliverableEmail($user->email)) {
            try {
                $passwordResetService->sendResetLink(
                    user: $user,
                    identifier: $input,
                    portal: $portal,
                    branchCode: $branchCode,
                );
            } catch (\Throwable $e) {
                report($e);

                return back()
                    ->withInput()
                    ->withErrors(['email' => 'Unable to send password reset email at this moment. Please try again later.']);
            }
        } else {
            AuditLog::record(
                event: 'password_reset_requested_unknown',
                description: "Password reset requested for unrecognized identifier [{$input}]."
            );
        }

        return back()->with('status', 'If an account matches that email or ID, we have sent a password reset link to its registered address. Please check your inbox.');
    }

    /**
     * Display the password reset view for the given token.
     */
    public function edit(Request $request, string $token): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('login');
        }

        $email = (string) $request->query('email', '');

        return view('superadmin.auth.reset-password', array_merge(
            $this->resolveSocietyBranding(),
            [
                'token' => $token,
                'email' => $email,
                'portal' => $this->normalizePortal($request->query('portal')),
                'branchCode' => $this->normalizeBranchCode($request->query('branch')),
            ]
        ));
    }

    /**
     * Reset the user's password using the submitted token.
     */
    public function update(Request $request, PasswordResetService $passwordResetService): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'portal' => ['nullable', 'string', 'max:20'],
            'branch' => ['nullable', 'string', 'max:50'],
        ]);

        $email = trim(strtolower((string) $request->input('email')));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            return back()
                ->withInput($request->only(['email', 'portal', 'branch']))
                ->withErrors(['email' => 'We could not find an account with that email address.']);
        }

        if (! $passwordResetService->resetPassword($user, (string) $request->input('token'), (string) $request->input('password'))) {
            return back()
                ->withInput($request->only(['email', 'portal', 'branch']))
                ->withErrors(['email' => 'This password reset link is invalid or has expired. Please request a new link.']);
        }

        $redirectUrl = $this->resolvePostResetLoginUrl(
            $this->normalizePortal($request->input('portal')),
            $this->normalizeBranchCode($request->input('branch'))
        );

        return redirect($redirectUrl)
            ->with('status', 'Your password has been reset successfully! You can now log in with your new password.');
    }

    private function normalizePortal(mixed $portal): ?string
    {
        if (! is_string($portal)) {
            return null;
        }

        $normalized = strtolower(trim($portal));

        return in_array($normalized, ['agent', 'branch', 'superadmin'], true) ? $normalized : null;
    }

    private function normalizeBranchCode(mixed $branch): ?string
    {
        if (! is_string($branch)) {
            return null;
        }

        $trimmed = trim($branch);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function resolvePostResetLoginUrl(?string $portal, ?string $branchCode): string
    {
        if ($portal === 'agent') {
            return route('agent.login');
        }

        if ($portal === 'branch' && $branchCode !== null) {
            $branch = Branch::whereRaw('LOWER(code) = ?', [strtolower($branchCode)])->first();
            if ($branch) {
                return route('branch.login', ['code' => $branch->code]);
            }
        }

        return route('login');
    }

    /**
     * Resolve society branding values safely from system settings.
     *
     * @return array{
     *     societyName: string,
     *     societyShortName: string,
     *     societyRegistrationNumber: ?string,
     *     societyEmail: ?string,
     *     societyPhone: ?string,
     *     societyAddress: ?string
     * }
     */
    private function resolveSocietyBranding(): array
    {
        $defaults = [
            'societyName' => 'Pristine Agro & Allied Multi State Co-operative Society Ltd.',
            'societyShortName' => (string) config('app.name', 'PAAMCO'),
            'societyRegistrationNumber' => null,
            'societyEmail' => null,
            'societyPhone' => null,
            'societyAddress' => null,
        ];

        try {
            if (! Schema::hasTable('settings')) {
                return $defaults;
            }

            $societyName = (string) Setting::get('society.name', $defaults['societyName']);
            $shortName = Setting::get('society.short_name');

            return [
                'societyName' => $societyName !== '' ? $societyName : $defaults['societyName'],
                'societyShortName' => is_string($shortName) && trim($shortName) !== ''
                    ? trim($shortName)
                    : $defaults['societyShortName'],
                'societyRegistrationNumber' => Setting::get('society.registration_number') ?: null,
                'societyEmail' => Setting::get('society.email') ?: null,
                'societyPhone' => Setting::get('society.phone') ?: null,
                'societyAddress' => Setting::get('society.address') ?: null,
            ];
        } catch (\Throwable) {
            return $defaults;
        }
    }
}
