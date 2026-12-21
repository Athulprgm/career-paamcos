<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DepositScheme;
use App\Models\SchemeType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Super Admin controller for managing master Deposit Types
 * (e.g., FD, DD, RD, Kisan) and synchronizing their payment, commission,
 * and maturity payout rules with Deposit Schemes.
 */
class DepositTypeController extends Controller
{
    /**
     * Display Deposit Types listing with filters, stats, and sync controls.
     */
    public function index(Request $request): View
    {
        $this->authorizeSuperAdmin();

        $query = SchemeType::query()
            ->withCount([
                'depositSchemes',
                'depositSchemes as active_schemes_count' => fn ($q) => $q->where('status', 'active'),
            ]);

        if ($request->filled('search')) {
            $query->search($request->string('search')->toString());
        }

        if ($request->filled('commission_duration')) {
            $query->where('commission_duration', strtolower($request->string('commission_duration')->toString()));
        }

        if ($request->filled('payment_frequency')) {
            $query->where('payment_frequency', strtolower($request->string('payment_frequency')->toString()));
        }

        if ($request->filled('payout_frequency')) {
            $query->where('payout_frequency', strtoupper($request->string('payout_frequency')->toString()));
        }

        if ($request->filled('status')) {
            if ($request->string('status')->toString() === 'active') {
                $query->where('is_active', true);
            } elseif ($request->string('status')->toString() === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $depositTypes = $query->orderBy('id')->paginate(15)->withQueryString();

        $stats = [
            'total' => SchemeType::count(),
            'active' => SchemeType::where('is_active', true)->count(),
            'inactive' => SchemeType::where('is_active', false)->count(),
            'linked_schemes' => DepositScheme::whereNotNull('scheme_type_id')->count(),
            'unlinked_schemes' => DepositScheme::whereNull('scheme_type_id')->count(),
        ];

        return view('admin.deposit-types.index', [
            'depositTypes' => $depositTypes,
            'stats' => $stats,
            'commissionDurations' => SchemeType::getCommissionDurations(),
            'paymentFrequencies' => SchemeType::getPaymentFrequencies(),
            'payoutFrequencies' => SchemeType::getPayoutFrequencies(),
            'calculationTypes' => SchemeType::getCalculationTypes(),
        ]);
    }

    /**
     * Show the form for creating a new Deposit Type.
     */
    public function create(): View
    {
        $this->authorizeSuperAdmin();

        return view('admin.deposit-types.create', [
            'commissionDurations' => SchemeType::getCommissionDurations(),
            'paymentFrequencies' => SchemeType::getPaymentFrequencies(),
            'payoutFrequencies' => SchemeType::getPayoutFrequencies(),
            'calculationTypes' => SchemeType::getCalculationTypes(),
            'tenureUnits' => SchemeType::getTenureUnits(),
        ]);
    }

    /**
     * Store a newly created Deposit Type in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        if ($request->filled('code')) {
            $request->merge([
                'code' => strtoupper(trim((string) $request->input('code'))),
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', 'alpha_dash', Rule::unique('scheme_types', 'code')],
            'commission_duration' => ['required', 'string', Rule::in(array_keys(SchemeType::getCommissionDurations()))],
            'payment_frequency' => ['required', 'string', Rule::in(array_keys(SchemeType::getPaymentFrequencies()))],
            'payout_frequency' => ['required', 'string', Rule::in(array_keys(SchemeType::getPayoutFrequencies()))],
            'calculation_type' => ['nullable', 'string', Rule::in(array_keys(SchemeType::getCalculationTypes()))],
            'default_tenure_unit' => ['nullable', 'string', Rule::in(array_keys(SchemeType::getTenureUnits()))],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $code = ! empty($validated['code'])
            ? strtoupper($validated['code'])
            : SchemeType::generateUniqueCode($validated['name']);

        $calcType = $validated['calculation_type'] ?? $this->inferCalculationType(
            $validated['name'],
            $validated['payment_frequency']
        );

        $depositType = SchemeType::create([
            'name' => trim($validated['name']),
            'code' => $code,
            'commission_duration' => strtolower($validated['commission_duration']),
            'payment_frequency' => strtolower($validated['payment_frequency']),
            'default_frequency' => strtoupper($validated['payment_frequency']),
            'payout_frequency' => strtoupper($validated['payout_frequency']),
            'calculation_type' => $calcType,
            'default_tenure_unit' => strtoupper($validated['default_tenure_unit'] ?? 'YEARS'),
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'created_by' => auth()->id(),
        ]);

        $syncedCount = $depositType->syncLinkedSchemes();

        AuditLog::record(
            'deposit_type.created',
            "Created Deposit Type: {$depositType->name} ({$depositType->code})",
            $depositType,
            null,
            $depositType->toArray()
        );

        $message = "Deposit Type \"{$depositType->name}\" ({$depositType->code}) created successfully.";
        if ($syncedCount > 0) {
            $message .= " Synchronized {$syncedCount} matching deposit scheme(s).";
        }

        return redirect()
            ->route('admin.deposit-types.index')
            ->with('success', $message);
    }

    /**
     * Show the form for editing an existing Deposit Type.
     */
    public function edit(SchemeType $depositType): View
    {
        $this->authorizeSuperAdmin();

        $depositType->loadCount('depositSchemes');

        return view('admin.deposit-types.edit', [
            'depositType' => $depositType,
            'commissionDurations' => SchemeType::getCommissionDurations(),
            'paymentFrequencies' => SchemeType::getPaymentFrequencies(),
            'payoutFrequencies' => SchemeType::getPayoutFrequencies(),
            'calculationTypes' => SchemeType::getCalculationTypes(),
            'tenureUnits' => SchemeType::getTenureUnits(),
        ]);
    }

    /**
     * Update an existing Deposit Type and optionally sync linked Deposit Schemes.
     */
    public function update(Request $request, SchemeType $depositType): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        if ($request->filled('code')) {
            $request->merge([
                'code' => strtoupper(trim((string) $request->input('code'))),
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'nullable',
                'string',
                'max:50',
                'alpha_dash',
                Rule::unique('scheme_types', 'code')->ignore($depositType->id),
            ],
            'commission_duration' => ['required', 'string', Rule::in(array_keys(SchemeType::getCommissionDurations()))],
            'payment_frequency' => ['required', 'string', Rule::in(array_keys(SchemeType::getPaymentFrequencies()))],
            'payout_frequency' => ['required', 'string', Rule::in(array_keys(SchemeType::getPayoutFrequencies()))],
            'calculation_type' => ['nullable', 'string', Rule::in(array_keys(SchemeType::getCalculationTypes()))],
            'default_tenure_unit' => ['nullable', 'string', Rule::in(array_keys(SchemeType::getTenureUnits()))],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'sync_schemes' => ['nullable', 'boolean'],
        ]);

        $oldValues = $depositType->toArray();
        $previousCode = $depositType->code;

        $code = ! empty($validated['code'])
            ? strtoupper($validated['code'])
            : SchemeType::generateUniqueCode($validated['name'], $depositType->id);

        $depositType->update([
            'name' => trim($validated['name']),
            'code' => $code,
            'commission_duration' => strtolower($validated['commission_duration']),
            'payment_frequency' => strtolower($validated['payment_frequency']),
            'default_frequency' => strtoupper($validated['payment_frequency']),
            'payout_frequency' => strtoupper($validated['payout_frequency']),
            'calculation_type' => $validated['calculation_type'] ?? $depositType->calculation_type,
            'default_tenure_unit' => strtoupper($validated['default_tenure_unit'] ?? $depositType->default_tenure_unit),
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        $syncedCount = 0;
        if ($request->boolean('sync_schemes')) {
            $syncedCount = $depositType->syncLinkedSchemes($previousCode, false);
        }

        AuditLog::record(
            'deposit_type.updated',
            "Updated Deposit Type: {$depositType->name} ({$depositType->code})",
            $depositType,
            $oldValues,
            $depositType->fresh()->toArray()
        );

        $message = "Deposit Type \"{$depositType->name}\" updated successfully.";
        if ($syncedCount > 0) {
            $message .= " Synchronized {$syncedCount} linked deposit scheme(s).";
        }

        return redirect()
            ->route('admin.deposit-types.index')
            ->with('success', $message);
    }

    /**
     * Toggle active status of a Deposit Type.
     */
    public function toggleStatus(SchemeType $depositType): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        $oldStatus = $depositType->is_active;
        $depositType->update(['is_active' => ! $oldStatus]);

        AuditLog::record(
            'deposit_type.status_toggled',
            "Changed Deposit Type \"{$depositType->name}\" status to ".($depositType->is_active ? 'Active' : 'Inactive'),
            $depositType,
            ['is_active' => $oldStatus],
            ['is_active' => $depositType->is_active]
        );

        return redirect()
            ->back()
            ->with('success', "Deposit Type \"{$depositType->name}\" is now ".($depositType->is_active ? 'Active' : 'Inactive').'.');
    }

    /**
     * Synchronize all linked Deposit Schemes with this Deposit Type's defaults.
     */
    public function syncSchemes(SchemeType $depositType): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        $syncedCount = $depositType->syncLinkedSchemes($depositType->code, false);

        AuditLog::record(
            'deposit_type.schemes_synced',
            "Synchronized {$syncedCount} Deposit Scheme(s) with Deposit Type {$depositType->name} ({$depositType->code})",
            $depositType
        );

        return redirect()
            ->back()
            ->with('success', "Synchronized {$syncedCount} Deposit Scheme(s) with \"{$depositType->name}\" ({$depositType->code}).");
    }

    /**
     * Remove a Deposit Type if no Deposit Schemes rely on it.
     */
    public function destroy(SchemeType $depositType): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        $linkedCount = $depositType->depositSchemes()->count();
        if ($linkedCount > 0) {
            return redirect()
                ->back()
                ->with('error', "Cannot delete \"{$depositType->name}\" because {$linkedCount} deposit scheme(s) are linked to it. Reassign or remove those schemes first.");
        }

        $oldValues = $depositType->toArray();
        $name = $depositType->name;
        $code = $depositType->code;
        $depositType->delete();

        AuditLog::record(
            'deposit_type.deleted',
            "Deleted Deposit Type: {$name} ({$code})",
            null,
            $oldValues
        );

        return redirect()
            ->route('admin.deposit-types.index')
            ->with('success', "Deposit Type \"{$name}\" ({$code}) deleted successfully.");
    }

    /**
     * JSON endpoint: preview an auto-generated code from the Deposit Type name.
     */
    public function previewCode(Request $request): JsonResponse
    {
        $this->authorizeSuperAdmin();

        $name = trim((string) $request->query('name', ''));
        $ignoreId = $request->filled('ignore_id') ? (int) $request->query('ignore_id') : null;

        if ($name === '') {
            return response()->json(['code' => '']);
        }

        return response()->json([
            'code' => SchemeType::generateUniqueCode($name, $ignoreId),
        ]);
    }

    /**
     * JSON endpoint: return normalized Deposit Type defaults for form syncing.
     */
    public function details(SchemeType $depositType): JsonResponse
    {
        $this->authorizeSuperAdmin();

        return response()->json($depositType->toFrontendConfig());
    }

    /**
     * Infer a sensible default calculation mode from name & payment pay frequency.
     */
    protected function inferCalculationType(string $name, string $paymentFrequency): string
    {
        $upperName = strtoupper($name);
        if (str_contains($upperName, 'DOUBLE') || str_contains($upperName, 'DOUBL')) {
            return SchemeType::CALC_DOUBLE;
        }

        return match (strtolower($paymentFrequency)) {
            'daily' => SchemeType::CALC_DAILY,
            'weekly', 'monthly' => SchemeType::CALC_RECURRING,
            default => SchemeType::CALC_LUMP_SUM,
        };
    }

    /**
     * Enforce Super Admin access.
     */
    protected function authorizeSuperAdmin(): void
    {
        if (! auth()->check() || ! auth()->user()->isSuperAdmin()) {
            abort(403, 'Access denied: Super Admin privileges required to manage deposit types.');
        }
    }
}
