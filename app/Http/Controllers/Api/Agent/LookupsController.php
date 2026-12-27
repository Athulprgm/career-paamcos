<?php

namespace App\Http\Controllers\Api\Agent;

use App\Models\AgentRank;
use App\Models\Branch;
use App\Models\DepositPenaltyPolicy;
use App\Models\DepositPreclosurePolicy;
use App\Models\DepositScheme;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Services\NomineeKycSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LookupsController extends BaseAgentApiController
{
    /**
     * Return bootstrap lookups bundle for mobile app initialization.
     */
    public function bootstrap(Request $request): JsonResponse
    {
        $this->getAuthenticatedAgent();

        $branches = Branch::where('is_active', true)
            ->orWhereNull('is_active')
            ->orderBy('name')
            ->get()
            ->map(function ($b) {
                return [
                    'id' => (int) $b->id,
                    'name' => (string) $b->name,
                    'code' => (string) ($b->code ?? 'BR'.$b->id),
                    'phone' => $b->phone ?? null,
                    'city' => $b->city ?? $b->place ?? null,
                ];
            });

        $schemes = DepositScheme::where('status', DepositScheme::STATUS_ACTIVE)
            ->orWhere('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(function ($s) {
                return [
                    'id' => (int) $s->id,
                    'name' => (string) $s->name,
                    'code' => (string) ($s->code ?? $s->scheme_code ?? 'SCH'.$s->id),
                    'type' => (string) ($s->scheme_type ?? $s->type ?? 'RD'),
                    'interest_rate' => (float) ($s->interest_rate ?? 0),
                    'min_amount' => (float) ($s->min_amount ?? $s->minimum_deposit_amount ?? 100),
                ];
            });

        $ranks = AgentRank::where('status', 'active')
            ->orWhere('status', 'ACTIVE')
            ->orWhereNull('status')
            ->orderBy('level')
            ->get()
            ->map(function ($r) {
                return [
                    'id' => (int) $r->id,
                    'name' => (string) $r->name,
                    'code' => (string) ($r->code ?? 'RNK'.$r->id),
                    'level' => (int) ($r->level ?? $r->sort_order ?? 1),
                ];
            });

        $preclosurePolicies = DepositPreclosurePolicy::active()
            ->effectiveOn(now()->toDateString())
            ->whereNull('deposit_scheme_id')
            ->orderBy('scheme_category')
            ->orderBy('tenure_years')
            ->get()
            ->map(fn (DepositPreclosurePolicy $p): array => $p->toSnapshot())
            ->values();

        $rdPenaltyPolicy = DepositPenaltyPolicy::resolveFor(now()->toDateString());

        return response()->json([
            'branches' => $branches,
            'schemes' => $schemes,
            'ranks' => $ranks,
            'share_config' => [
                'share_value' => ShareAccount::SHARE_VALUE,
                'min_agent_initial_shares' => ShareAccount::MIN_AGENT_INITIAL_SHARES,
                'min_customer_initial_shares' => ShareAccount::MIN_CUSTOMER_INITIAL_SHARES,
                'payment_modes' => ShareTransaction::PAYMENT_MODES,
            ],
            'nominee_genders' => NomineeKycSanitizer::GENDER_OPTIONS,
            'dd_pigmy_rates' => [
                1 => ['interest_rate' => 6.00, 'holding_months' => 7, 'pre_eligibility_deduction_percent' => 4.00],
                2 => ['interest_rate' => 6.50, 'holding_months' => 18, 'pre_eligibility_deduction_percent' => 5.00],
                3 => ['interest_rate' => 7.00, 'holding_months' => 24, 'pre_eligibility_deduction_percent' => 5.00],
            ],
            'preclosure_policies' => $preclosurePolicies,
            'rd_penalty_policy' => $rdPenaltyPolicy ? [
                'policy_version' => (int) $rdPenaltyPolicy->policy_version,
                'grace_period_days' => (int) $rdPenaltyPolicy->grace_period_days,
                'penalty_percent' => (float) $rdPenaltyPolicy->penalty_percent,
                'penalty_frequency' => (string) $rdPenaltyPolicy->penalty_frequency,
            ] : null,
        ]);
    }
}
