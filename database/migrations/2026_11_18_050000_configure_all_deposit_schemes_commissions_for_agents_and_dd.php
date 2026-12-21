<?php

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\Commission;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\DepositSchemeRankCommission;
use App\Services\FdCommissionSchemeService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $ddAgent = Agent::getDeputyDirectorAgent();
        $ranks = AgentRank::orderBy('level')->orderBy('sort_order')->get();
        $facilitator = $ranks->firstWhere('level', 1) ?? $ranks->firstWhere('code', 'FACILITATOR') ?? AgentRank::where('level', 1)->first();
        $deputyDirectorRank = $ranks->firstWhere('level', 12) ?? $ranks->firstWhere('code', 'DEPUTY_DIRECTOR') ?? AgentRank::where('level', 12)->first();

        // 1. Configure KSP (Kissan Samrudhi Plan) schemes: KSP1Y through KSP10Y
        // Standard FD matrix: Facilitator = tenure * 1.00%, Ranks 2-6 = 1.00% each, Ranks 7-8 = 0.50% each, Ranks 9-11 = 0.25% each, Deputy Director = 0.25%
        for ($yr = 1; $yr <= 10; $yr++) {
            $kspCode = "KSP{$yr}Y";
            $scheme = DepositScheme::where('code', $kspCode)->first();
            if ($scheme) {
                $totalPool = 0.00;
                $rankSnapshot = [];

                foreach ($ranks as $rank) {
                    $lvl = (int) ($rank->level ?? $rank->sort_order ?? 1);
                    $rate = match (true) {
                        $lvl === 1 => (float) min(10.00, max(1.00, $yr * 1.00)), // Sourcing Agent (1% to 10%)
                        $lvl >= 2 && $lvl <= 6 => 1.00,
                        $lvl >= 7 && $lvl <= 8 => 0.50,
                        default => 0.25, // Levels 9 to 12 (including Deputy Director = 0.25%)
                    };

                    DepositSchemeRankCommission::updateOrCreate(
                        [
                            'deposit_scheme_id' => $scheme->id,
                            'rank_id' => $rank->id,
                            'payout_year' => $yr,
                        ],
                        [
                            'commission_percentage' => $rate,
                            'is_eligible' => true,
                        ]
                    );

                    $totalPool += $rate;
                    $rankSnapshot[] = [
                        'rank_id' => $rank->id,
                        'is_eligible' => true,
                        'commission_percentage' => $rate,
                        'payout_year' => $yr,
                    ];
                }

                $scheme->update(['total_commission_percentage' => $totalPool]);
                app(FdCommissionSchemeService::class)->syncCommissionRules($scheme, $rankSnapshot);
            }
        }

        // 2. Configure RD 7 Year (RD7Y): Ensure Deputy Director has allotted 0.25% and ranks are eligible
        $rd7Scheme = DepositScheme::where('code', 'RD7Y')->first();
        if ($rd7Scheme) {
            $totalPool = 0.00;
            $rankSnapshot = [];

            foreach ($ranks as $rank) {
                $lvl = (int) ($rank->level ?? $rank->sort_order ?? 1);
                $rate = match (true) {
                    $lvl === 1 => 4.00, // Facilitator
                    $lvl >= 2 && $lvl <= 6 => 0.50,
                    $lvl >= 7 && $lvl <= 8 => 0.25,
                    default => 0.25, // Levels 9 to 12 (Deputy Director = 0.25%)
                };

                DepositSchemeRankCommission::updateOrCreate(
                    [
                        'deposit_scheme_id' => $rd7Scheme->id,
                        'rank_id' => $rank->id,
                        'payout_year' => 7,
                    ],
                    [
                        'commission_percentage' => $rate,
                        'is_eligible' => true,
                    ]
                );

                $totalPool += $rate;
                $rankSnapshot[] = [
                    'rank_id' => $rank->id,
                    'is_eligible' => true,
                    'commission_percentage' => $rate,
                    'payout_year' => 7,
                ];
            }

            $rd7Scheme->update(['total_commission_percentage' => $totalPool]);
            app(FdCommissionSchemeService::class)->syncCommissionRules($rd7Scheme, $rankSnapshot);
        }

        // 3. Configure MRP (Monthly Return Plan) schemes: MISMRP1Y to MISMRP6Y
        for ($yr = 1; $yr <= 6; $yr++) {
            $mrpCode = "MISMRP{$yr}Y";
            $scheme = DepositScheme::where('code', $mrpCode)->first();
            if ($scheme) {
                $totalPool = 0.00;
                $rankSnapshot = [];

                foreach ($ranks as $rank) {
                    $lvl = (int) ($rank->level ?? $rank->sort_order ?? 1);
                    $rate = match (true) {
                        $lvl === 1 => (float) $yr * 1.00, // Facilitator (1% to 6%)
                        $lvl >= 2 && $lvl <= 6 => 1.00,
                        $lvl >= 7 && $lvl <= 8 => 0.50,
                        default => 0.25, // Levels 9 to 12 (Deputy Director = 0.25%)
                    };

                    DepositSchemeRankCommission::updateOrCreate(
                        [
                            'deposit_scheme_id' => $scheme->id,
                            'rank_id' => $rank->id,
                            'payout_year' => $yr,
                        ],
                        [
                            'commission_percentage' => $rate,
                            'is_eligible' => true,
                        ]
                    );

                    $totalPool += $rate;
                    $rankSnapshot[] = [
                        'rank_id' => $rank->id,
                        'is_eligible' => true,
                        'commission_percentage' => $rate,
                        'payout_year' => $yr,
                    ];
                }

                $scheme->update(['total_commission_percentage' => $totalPool]);
                app(FdCommissionSchemeService::class)->syncCommissionRules($scheme, $rankSnapshot);
            }
        }

        // 4. Ensure all FD1Y to FD6Y schemes have Deputy Director allotted at 0.25%
        for ($yr = 1; $yr <= 6; $yr++) {
            $fdCode = "FD{$yr}Y";
            $scheme = DepositScheme::where('code', $fdCode)->first();
            if ($scheme && $deputyDirectorRank) {
                DepositSchemeRankCommission::updateOrCreate(
                    [
                        'deposit_scheme_id' => $scheme->id,
                        'rank_id' => $deputyDirectorRank->id,
                        'payout_year' => $yr,
                    ],
                    [
                        'commission_percentage' => 0.25,
                        'is_eligible' => true,
                    ]
                );
            }
        }

        // 5. Link DEP000001 to FD1Y and ensure Deputy Director commission exists
        $dep1 = Deposit::where('deposit_number', 'DEP000001')->first();
        if ($dep1) {
            $fd1Scheme = DepositScheme::where('code', 'FD1Y')->first();
            if ($fd1Scheme && empty($dep1->deposit_scheme_id)) {
                $dep1->update([
                    'deposit_scheme_id' => $fd1Scheme->id,
                    'deposit_type' => 'FD',
                    'tenure' => 1,
                    'tenure_unit' => 'YEARS',
                ]);
            }

            if ($ddAgent) {
                $hasDdComm = Commission::where('deposit_id', $dep1->id)
                    ->where('agent_id', $ddAgent->id)
                    ->exists();

                if (! $hasDdComm) {
                    $rate = 0.25;
                    $amount = round(((float) $dep1->amount) * ($rate / 100), 2);
                    $commNum = Commission::generateCommissionNumber();

                    Commission::create([
                        'commission_number' => $commNum,
                        'commission_id' => $commNum,
                        'agent_id' => $ddAgent->id,
                        'branch_id' => $ddAgent->branch_id ?? $dep1->branch_id,
                        'customer_id' => $dep1->customer_id,
                        'deposit_id' => $dep1->id,
                        'deposit_scheme_id' => $dep1->deposit_scheme_id,
                        'base_amount' => (float) $dep1->amount,
                        'rate' => $rate,
                        'commission_rate' => $rate,
                        'calculated_amount' => $amount,
                        'commission_amount' => $amount,
                        'status' => Commission::STATUS_PENDING,
                        'period' => now()->format('Y-m'),
                        'member_code' => $ddAgent->member_code ?? $ddAgent->agent_id,
                        'rank_id' => $deputyDirectorRank?->id ?? $ddAgent->rank_id,
                        'payout_year' => 1,
                        'notes' => "Tenure Year 1 (1-year deposit) override commission from downline Agent {$dep1->agent?->name} for Deposit {$dep1->deposit_number}",
                        'payout_remarks' => "Year 1 override commission at {$rate}%",
                    ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Non-destructive
    }
};
