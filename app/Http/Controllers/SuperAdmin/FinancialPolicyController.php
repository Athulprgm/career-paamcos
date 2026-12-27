<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Deposit;
use App\Models\DepositPenaltyPolicy;
use App\Models\DepositPreclosurePolicy;
use App\Models\DepositScheme;
use App\Services\DepositSettlementService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FinancialPolicyController extends Controller
{
    /**
     * Display versioned effective-date pre-closure policies (FD, RD, DD/Pigmy)
     * and RD installment late-penalty policies.
     */
    public function index(Request $request): View
    {
        $categoryFilter = strtoupper(trim((string) $request->query('category', '')));

        $preclosureQuery = DepositPreclosurePolicy::with(['scheme:id,name,code', 'creator:id,name'])
            ->orderBy('scheme_category')
            ->orderBy('tenure_years')
            ->orderByDesc('policy_version');

        if (in_array($categoryFilter, [
            DepositPreclosurePolicy::CATEGORY_FD,
            DepositPreclosurePolicy::CATEGORY_RD,
            DepositPreclosurePolicy::CATEGORY_DD,
        ], true)) {
            $preclosureQuery->where('scheme_category', $categoryFilter);
        }

        $preclosurePolicies = $preclosureQuery->get();

        $penaltyPolicies = DepositPenaltyPolicy::with(['scheme:id,name,code', 'creator:id,name'])
            ->orderBy('scheme_category')
            ->orderByDesc('policy_version')
            ->get();

        $schemes = DepositScheme::active()->orderBy('scheme_type')->orderBy('tenure')->get(['id', 'name', 'code', 'scheme_type', 'tenure']);

        return view('superadmin.financial-policies.index', compact(
            'preclosurePolicies',
            'penaltyPolicies',
            'schemes',
            'categoryFilter'
        ));
    }

    /**
     * Create a new versioned, effective-date-based pre-closure policy without mutating historical versions.
     */
    public function storePreclosurePolicy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'scheme_category' => ['required', Rule::in([
                DepositPreclosurePolicy::CATEGORY_FD,
                DepositPreclosurePolicy::CATEGORY_RD,
                DepositPreclosurePolicy::CATEGORY_DD,
            ])],
            'deposit_scheme_id' => ['nullable', 'integer', 'exists:deposit_schemes,id'],
            'tenure_years' => ['required', 'integer', 'min:1', 'max:20'],
            'holding_period_months' => ['required', 'integer', 'min:0', 'max:240'],
            'pre_eligibility_deduction_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'eligible_interest_rate' => ['required', 'numeric', 'min:0', 'max:30'],
            'eligible_payout_mode' => ['required', Rule::in([
                DepositPreclosurePolicy::PAYOUT_SIMPLE_INTEREST,
                DepositPreclosurePolicy::PAYOUT_PRINCIPAL_ONLY,
            ])],
            'allow_before_holding_period' => ['nullable', 'boolean'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $category = $validated['scheme_category'];
        $tenureYears = (int) $validated['tenure_years'];
        $schemeId = ! empty($validated['deposit_scheme_id']) ? (int) $validated['deposit_scheme_id'] : null;
        $this->ensureSchemeMatchesCategory($schemeId, $category);

        $policyKey = $schemeId !== null
            ? "{$category}_SCH{$schemeId}_{$tenureYears}Y"
            : "{$category}_{$tenureYears}Y";

        $calcMethod = match (true) {
            $validated['eligible_payout_mode'] === DepositPreclosurePolicy::PAYOUT_PRINCIPAL_ONLY => DepositPreclosurePolicy::METHOD_DD_PRINCIPAL_ONLY,
            $category === DepositPreclosurePolicy::CATEGORY_RD => DepositPreclosurePolicy::METHOD_RD_SIMPLE_PRODUCT,
            default => DepositPreclosurePolicy::METHOD_ACTUAL_365_SIMPLE,
        };

        $effectiveFrom = Carbon::parse($validated['effective_from'])->toDateString();

        $policy = DB::transaction(function () use ($validated, $policyKey, $category, $schemeId, $tenureYears, $calcMethod, $effectiveFrom, $request): DepositPreclosurePolicy {
            $latestVersion = (int) (DepositPreclosurePolicy::withTrashed()
                ->where('policy_key', $policyKey)
                ->lockForUpdate()
                ->max('policy_version') ?? 0);

            // Auto-close open-ended prior versions strictly before the new effective_from date
            // so existing deposits retain their historical policy version.
            // A version with an end date only overrides the prior one temporarily, so that stays open.
            if (empty($validated['effective_to'])) {
                DepositPreclosurePolicy::where('policy_key', $policyKey)
                    ->where('is_active', true)
                    ->whereNull('effective_to')
                    ->whereDate('effective_from', '<', $effectiveFrom)
                    ->update(['effective_to' => Carbon::parse($effectiveFrom)->subDay()->toDateString()]);
            }

            $created = DepositPreclosurePolicy::create([
                'policy_key' => $policyKey,
                'policy_version' => $latestVersion + 1,
                'scheme_category' => $category,
                'deposit_scheme_id' => $schemeId,
                'tenure_years' => $tenureYears,
                'holding_period_months' => (int) $validated['holding_period_months'],
                'pre_eligibility_deduction_percent' => number_format((float) $validated['pre_eligibility_deduction_percent'], 2, '.', ''),
                'eligible_interest_rate' => $validated['eligible_payout_mode'] === DepositPreclosurePolicy::PAYOUT_PRINCIPAL_ONLY
                    ? '0.00'
                    : number_format((float) $validated['eligible_interest_rate'], 2, '.', ''),
                'eligible_payout_mode' => $validated['eligible_payout_mode'],
                'interest_calculation_method' => $calcMethod,
                'allow_before_holding_period' => $request->boolean('allow_before_holding_period', true),
                'effective_from' => $effectiveFrom,
                'effective_to' => $validated['effective_to'] ?? null,
                'is_active' => true,
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            AuditLog::record(
                event: 'preclosure_policy_version_created',
                description: "Published pre-closure policy [{$created->policy_key}] v{$created->policy_version} effective {$effectiveFrom} (Holding: {$created->holding_period_months}m, Deduction: {$created->pre_eligibility_deduction_percent}%, Eligible Rate: {$created->eligible_interest_rate}%).",
                auditable: $created,
                newValues: $created->toSnapshot()
            );

            return $created;
        });

        return redirect()->route('superadmin.financial-policies.index')
            ->with('success', "Pre-closure policy {$policy->policy_key} v{$policy->policy_version} created effective {$policy->effective_from->format('d M Y')}. Existing deposits retain prior effective-date versions.");
    }

    /**
     * Create a new versioned, effective-date-based RD installment penalty policy.
     */
    public function storePenaltyPolicy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'deposit_scheme_id' => ['nullable', 'integer', 'exists:deposit_schemes,id'],
            'grace_period_days' => ['required', 'integer', 'min:0', 'max:90'],
            'penalty_percent' => ['required', 'numeric', 'min:0', 'max:25'],
            'calculation_base' => ['required', Rule::in([
                DepositPenaltyPolicy::BASE_UNPAID_SHORTFALL,
                DepositPenaltyPolicy::BASE_INSTALLMENT_DUE,
            ])],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $schemeId = ! empty($validated['deposit_scheme_id']) ? (int) $validated['deposit_scheme_id'] : null;
        $this->ensureSchemeMatchesCategory($schemeId, DepositPenaltyPolicy::CATEGORY_RD);
        $policyKey = $schemeId !== null
            ? "RD_INSTALLMENT_LATE_PENALTY_SCH{$schemeId}"
            : 'RD_INSTALLMENT_LATE_PENALTY';
        $effectiveFrom = Carbon::parse($validated['effective_from'])->toDateString();

        $policy = DB::transaction(function () use ($validated, $schemeId, $policyKey, $effectiveFrom): DepositPenaltyPolicy {
            $latestVersion = (int) (DepositPenaltyPolicy::withTrashed()
                ->where('policy_key', $policyKey)
                ->lockForUpdate()
                ->max('policy_version') ?? 0);

            // A version with an end date only overrides the prior one temporarily, so that stays open.
            if (empty($validated['effective_to'])) {
                DepositPenaltyPolicy::where('policy_key', $policyKey)
                    ->where('is_active', true)
                    ->whereNull('effective_to')
                    ->whereDate('effective_from', '<', $effectiveFrom)
                    ->update(['effective_to' => Carbon::parse($effectiveFrom)->subDay()->toDateString()]);
            }

            $created = DepositPenaltyPolicy::create([
                'policy_key' => $policyKey,
                'policy_version' => $latestVersion + 1,
                'scheme_category' => DepositPenaltyPolicy::CATEGORY_RD,
                'deposit_scheme_id' => $schemeId,
                'grace_period_days' => (int) $validated['grace_period_days'],
                'penalty_percent' => number_format((float) $validated['penalty_percent'], 2, '.', ''),
                'penalty_frequency' => DepositPenaltyPolicy::FREQUENCY_ONE_TIME_FLAT,
                'calculation_base' => $validated['calculation_base'],
                'effective_from' => $effectiveFrom,
                'effective_to' => $validated['effective_to'] ?? null,
                'is_active' => true,
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            AuditLog::record(
                event: 'penalty_policy_version_created',
                description: "Published RD penalty policy [{$created->policy_key}] v{$created->policy_version} effective {$effectiveFrom} (Grace: {$created->grace_period_days} days, Penalty: {$created->penalty_percent}%).",
                auditable: $created,
                newValues: $created->only([
                    'policy_key', 'policy_version', 'grace_period_days', 'penalty_percent',
                    'penalty_frequency', 'calculation_base', 'effective_from', 'effective_to',
                ])
            );

            return $created;
        });

        return redirect()->route('superadmin.financial-policies.index')
            ->with('success', "RD penalty policy {$policy->policy_key} v{$policy->policy_version} created effective {$policy->effective_from->format('d M Y')}.");
    }

    public function togglePreclosurePolicy(DepositPreclosurePolicy $policy): RedirectResponse
    {
        $old = (bool) $policy->is_active;
        DB::transaction(function () use ($policy, $old): void {
            $policy->update([
                'is_active' => ! $old,
                'updated_by' => auth()->id(),
            ]);

            if ($old) {
                $this->restorePriorVersion($policy);
            }
        });

        AuditLog::record(
            event: 'preclosure_policy_toggled',
            description: "Toggled pre-closure policy [{$policy->policy_key}] v{$policy->policy_version} active state from ".($old ? 'ACTIVE' : 'INACTIVE').' to '.($policy->is_active ? 'ACTIVE' : 'INACTIVE').'.',
            auditable: $policy,
            oldValues: ['is_active' => $old],
            newValues: ['is_active' => (bool) $policy->is_active]
        );

        return redirect()->back()->with('success', "Policy {$policy->policy_key} v{$policy->policy_version} status updated.");
    }

    public function togglePenaltyPolicy(DepositPenaltyPolicy $policy): RedirectResponse
    {
        $old = (bool) $policy->is_active;
        DB::transaction(function () use ($policy, $old): void {
            $policy->update([
                'is_active' => ! $old,
                'updated_by' => auth()->id(),
            ]);

            if ($old) {
                $this->restorePriorVersion($policy);
            }
        });

        AuditLog::record(
            event: 'penalty_policy_toggled',
            description: "Toggled RD penalty policy [{$policy->policy_key}] v{$policy->policy_version} active state from ".($old ? 'ACTIVE' : 'INACTIVE').' to '.($policy->is_active ? 'ACTIVE' : 'INACTIVE').'.',
            auditable: $policy,
            oldValues: ['is_active' => $old],
            newValues: ['is_active' => (bool) $policy->is_active]
        );

        return redirect()->back()->with('success', "Penalty policy {$policy->policy_key} v{$policy->policy_version} status updated.");
    }

    /**
     * Give a disabled version's date range back to the version it replaced.
     */
    private function restorePriorVersion(DepositPreclosurePolicy|DepositPenaltyPolicy $policy): void
    {
        $replacedOn = $policy->effective_from->copy()->subDay()->toDateString();

        // Keep the prior version closed only while a later active version continues after this one.
        $hasSuccessor = $policy->effective_to !== null && $policy->newQuery()
            ->where('policy_key', $policy->policy_key)
            ->where('is_active', true)
            ->whereDate('effective_from', $policy->effective_to->copy()->addDay()->toDateString())
            ->exists();

        $policy->newQuery()
            ->where('policy_key', $policy->policy_key)
            ->whereKeyNot($policy->getKey())
            ->whereDate('effective_to', $replacedOn)
            ->update(['effective_to' => $hasSuccessor ? $policy->effective_to->toDateString() : null]);
    }

    private function ensureSchemeMatchesCategory(?int $schemeId, string $category): void
    {
        if ($schemeId === null) {
            return;
        }

        $scheme = DepositScheme::findOrFail($schemeId);
        $schemeCategory = app(DepositSettlementService::class)->resolveCategory(new Deposit([
            'deposit_type' => $scheme->scheme_type,
            'collection_frequency' => $scheme->collection_frequency,
        ]));

        if ($schemeCategory !== $category) {
            $label = [
                DepositPreclosurePolicy::CATEGORY_FD => 'Fixed Deposit (FD)',
                DepositPreclosurePolicy::CATEGORY_RD => 'Recurring Deposit (RD)',
                DepositPreclosurePolicy::CATEGORY_DD => 'Daily / Pigmy (DD)',
            ][$category];

            throw ValidationException::withMessages([
                'deposit_scheme_id' => "The chosen scheme is not a {$label} scheme.",
            ]);
        }
    }
}
