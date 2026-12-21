<?php

namespace Database\Seeders;

use App\Models\CareerLevel;
use App\Models\DepositScheme;
use App\Models\PromotionRankTarget;
use App\Models\PromotionRule;
use App\Models\PromotionSchemeWeightage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PromotionWeightageSeeder extends Seeder
{
    /**
     * Seed standard promotion target weightages, Deputy Director (Rank 12) overrides,
     * versioned rank targets from existing promotion_rules/ranks, and default policy settings.
     *
     * Note: Does NOT invent weightages for unspecified schemes (e.g. FD 4Y, RD 4Y, KSP, MIS/MRP, FD241Y)
     * and does NOT modify any commission percentages or gap commission rules.
     */
    public function run(): void
    {
        $effectiveFrom = '2026-04-01';

        // 1. Standard FD & RD promotion weightages (Section 1 of specification)
        $standardMatrix = [
            'FD' => [
                1 => '20.0000',
                2 => '30.0000',
                3 => '40.0000',
                5 => '80.0000',
                6 => '80.0000',
            ],
            'RD' => [
                1 => '20.0000',
                2 => '30.0000',
                3 => '40.0000',
                5 => '80.0000',
                6 => '80.0000',
                7 => '90.0000',
            ],
        ];

        foreach ($standardMatrix as $schemeType => $tenureMap) {
            foreach ($tenureMap as $years => $weightage) {
                $key = "std:{$schemeType}:{$years}y:v1";
                PromotionSchemeWeightage::updateOrCreate(
                    ['unique_key' => $key],
                    [
                        'promotion_rule_id' => null,
                        'target_rank_id' => null,
                        'deposit_scheme_id' => null,
                        'scheme_type' => $schemeType,
                        'tenure_years' => $years,
                        'tenure_months' => $years * 12,
                        'weightage_percentage' => $weightage,
                        'rule_version' => 1,
                        'effective_from' => $effectiveFrom,
                        'effective_to' => null,
                        'is_active' => true,
                        'is_standard_default' => true,
                        'calculation_basis' => null,
                        'notes' => "Standard {$years} Year {$schemeType} promotion weightage",
                    ]
                );
            }
        }

        // Link exact active standard FD/RD schemes by code (excluding KSP/MIS/FD241Y/FD4Y/RD4Y)
        $standardSchemeCodes = [
            'FD1Y' => ['type' => 'FD', 'years' => 1, 'weight' => '20.0000'],
            'FD2Y' => ['type' => 'FD', 'years' => 2, 'weight' => '30.0000'],
            'FD3Y' => ['type' => 'FD', 'years' => 3, 'weight' => '40.0000'],
            'FD5Y' => ['type' => 'FD', 'years' => 5, 'weight' => '80.0000'],
            'FD6Y' => ['type' => 'FD', 'years' => 6, 'weight' => '80.0000'],
            'RD1Y' => ['type' => 'RD', 'years' => 1, 'weight' => '20.0000'],
            'RD2Y' => ['type' => 'RD', 'years' => 2, 'weight' => '30.0000'],
            'RD3Y' => ['type' => 'RD', 'years' => 3, 'weight' => '40.0000'],
            'RD5Y' => ['type' => 'RD', 'years' => 5, 'weight' => '80.0000'],
            'RD6Y' => ['type' => 'RD', 'years' => 6, 'weight' => '80.0000'],
            'RD7Y' => ['type' => 'RD', 'years' => 7, 'weight' => '90.0000'],
        ];

        $schemesByCode = DepositScheme::query()
            ->whereIn('code', array_keys($standardSchemeCodes))
            ->get()
            ->keyBy('code');

        foreach ($standardSchemeCodes as $code => $meta) {
            $scheme = $schemesByCode->get($code);
            if (! $scheme) {
                continue;
            }

            $key = "std:scheme:{$scheme->id}:v1";
            PromotionSchemeWeightage::updateOrCreate(
                ['unique_key' => $key],
                [
                    'promotion_rule_id' => null,
                    'target_rank_id' => null,
                    'deposit_scheme_id' => $scheme->id,
                    'scheme_type' => $meta['type'],
                    'tenure_years' => $meta['years'],
                    'tenure_months' => $meta['years'] * 12,
                    'weightage_percentage' => $meta['weight'],
                    'rule_version' => 1,
                    'effective_from' => $effectiveFrom,
                    'effective_to' => null,
                    'is_active' => true,
                    'is_standard_default' => true,
                    'calculation_basis' => null,
                    'notes' => "Standard scheme weightage for {$scheme->name} ({$scheme->code})",
                ]
            );

            // Backfill FD6Y null promotion_target_percentage without touching unspecified schemes
            if ($code === 'FD6Y' && $scheme->promotion_target_percentage === null) {
                $scheme->update(['promotion_target_percentage' => '80.00']);
            }
        }

        // 2. Deputy Director (Rank 12) Special Promotion Weightage Overrides (Section 2)
        $deputyDirector = CareerLevel::query()
            ->where('level', 12)
            ->orWhere('code', 'DEPUTY_DIRECTOR')
            ->first();

        if ($deputyDirector) {
            $ddMatrix = [
                1 => '20.0000',
                2 => '40.0000',
                3 => '50.0000',
            ];

            foreach (['FD', 'RD'] as $schemeType) {
                foreach ($ddMatrix as $years => $weightage) {
                    $key = "rank:{$deputyDirector->id}:{$schemeType}:{$years}y:v1";
                    PromotionSchemeWeightage::updateOrCreate(
                        ['unique_key' => $key],
                        [
                            'promotion_rule_id' => null,
                            'target_rank_id' => $deputyDirector->id,
                            'deposit_scheme_id' => null,
                            'scheme_type' => $schemeType,
                            'tenure_years' => $years,
                            'tenure_months' => $years * 12,
                            'weightage_percentage' => $weightage,
                            'rule_version' => 1,
                            'effective_from' => $effectiveFrom,
                            'effective_to' => null,
                            'is_active' => true,
                            'is_standard_default' => false,
                            'calculation_basis' => null,
                            'notes' => "Deputy Director (Rank 12) special override for {$years} Year {$schemeType}",
                        ]
                    );
                }
            }

            foreach (['FD1Y', 'FD2Y', 'FD3Y', 'RD1Y', 'RD2Y', 'RD3Y'] as $code) {
                $scheme = $schemesByCode->get($code);
                if (! $scheme) {
                    continue;
                }
                $years = $standardSchemeCodes[$code]['years'];
                $type = $standardSchemeCodes[$code]['type'];
                $weight = $ddMatrix[$years];

                $key = "rank:{$deputyDirector->id}:scheme:{$scheme->id}:v1";
                PromotionSchemeWeightage::updateOrCreate(
                    ['unique_key' => $key],
                    [
                        'promotion_rule_id' => null,
                        'target_rank_id' => $deputyDirector->id,
                        'deposit_scheme_id' => $scheme->id,
                        'scheme_type' => $type,
                        'tenure_years' => $years,
                        'tenure_months' => $years * 12,
                        'weightage_percentage' => $weight,
                        'rule_version' => 1,
                        'effective_from' => $effectiveFrom,
                        'effective_to' => null,
                        'is_active' => true,
                        'is_standard_default' => false,
                        'calculation_basis' => null,
                        'notes' => "Deputy Director (Rank 12) special override for {$scheme->name} ({$scheme->code})",
                    ]
                );
            }
        }

        // 3. Seed versioned promotion_rank_targets from existing promotion_rules (no hardcoded rank names/amounts)
        $existingRules = PromotionRule::query()
            ->with(['fromRank', 'toRank'])
            ->where('status', PromotionRule::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();

        foreach ($existingRules as $rule) {
            if (! $rule->from_rank_id || ! $rule->to_rank_id) {
                continue;
            }

            $ruleKey = $rule->rule_key ?: "rank_{$rule->from_rank_id}_to_{$rule->to_rank_id}";
            if (! $rule->rule_key) {
                $rule->updateQuietly(['rule_key' => $ruleKey]);
            }

            PromotionRankTarget::firstOrCreate(
                [
                    'promotion_rule_id' => $rule->id,
                    'rule_version' => (int) ($rule->rule_version ?: 1),
                ],
                [
                    'from_rank_id' => $rule->from_rank_id,
                    'to_rank_id' => $rule->to_rank_id,
                    'financial_year_id' => $rule->financial_year_id,
                    'required_promotion_target' => $rule->min_team_deposit ?? 0.00,
                    'min_personal_target' => $rule->min_individual_deposit ?? 0.00,
                    'mandatory_fd_percentage' => $rule->fd_composition_percentage ?? 90.00,
                    'mandatory_rd_percentage' => $rule->rd_composition_percentage ?? 10.00,
                    'composition_enabled' => true,
                    'composition_basis' => $rule->composition_basis ?: PromotionRankTarget::COMPOSITION_BASIS_WEIGHTED,
                    'composition_mode' => $rule->composition_mode ?: PromotionRankTarget::COMPOSITION_MODE_MINIMUM,
                    'rd_calculation_basis' => $rule->rd_calculation_basis ?: PromotionRankTarget::RD_BASIS_CONTRACTED,
                    'contribution_scope' => $rule->contribution_scope ?: PromotionRankTarget::SCOPE_BOTH,
                    'downline_max_depth' => $rule->downline_max_depth,
                    'downline_levels' => $rule->downline_levels,
                    'eligible_source_rank_ids' => $rule->eligible_source_rank_ids,
                    'target_period' => $rule->calculation_period ?: PromotionRule::PERIOD_ALL_TIME,
                    'carry_forward_mode' => $rule->carry_forward_mode ?: PromotionRankTarget::CARRY_FULL,
                    'require_payment_verification' => (bool) ($rule->require_payment_verification ?? true),
                    'require_converted_lead' => (bool) ($rule->require_converted_lead ?? false),
                    'auto_promote' => ! (bool) $rule->requires_approval,
                    'post_promotion_reversal_policy' => $rule->post_promotion_reversal_policy ?: PromotionRankTarget::REVERSAL_MANUAL_REVIEW,
                    'effective_from' => $rule->effective_from?->toDateString() ?? $effectiveFrom,
                    'effective_to' => $rule->effective_to?->toDateString(),
                    'is_active' => true,
                    'notes' => "Synced from existing Promotion Rule #{$rule->id}: {$rule->name}",
                ]
            );
        }

        // 4. Seed policy settings defaults without overwriting existing user choices
        if (Schema::hasTable('settings')) {
            $defaults = [
                ['key' => 'career.composition_enabled', 'value' => '1', 'type' => 'boolean', 'description' => 'Enable or disable mandatory FD/RD composition validation for promotions'],
                ['key' => 'career.composition_basis', 'value' => 'weighted', 'type' => 'string', 'description' => 'FD/RD ratio basis: weighted (promotion credit) or actual (deposit amount)'],
                ['key' => 'career.composition_mode', 'value' => 'minimum', 'type' => 'string', 'description' => 'FD/RD validation mode: minimum qualification or exact composition'],
                ['key' => 'career.rd_calculation_basis', 'value' => 'contracted_amount', 'type' => 'string', 'description' => 'RD eligible calculation basis: contracted_amount, verified_installments, or total_installment_schedule'],
                ['key' => 'career.contribution_scope', 'value' => 'both', 'type' => 'string', 'description' => 'Promotion contribution scope: personal, downline, or both'],
                ['key' => 'career.carry_forward_mode', 'value' => 'full', 'type' => 'string', 'description' => 'Post-promotion carry-forward rule: none, excess_only, or full'],
                ['key' => 'career.require_payment_verification', 'value' => '1', 'type' => 'boolean', 'description' => 'Require verified payment/deposit status before promotion credit'],
                ['key' => 'career.require_converted_lead', 'value' => '0', 'type' => 'boolean', 'description' => 'Require a linked CONVERTED lead record for promotion credit'],
                ['key' => 'career.post_promotion_reversal_policy', 'value' => 'manual_review', 'type' => 'string', 'description' => 'Policy for cancelled/reversed deposits after promotion: manual_review, flag_only, or deduct_next_cycle'],
                ['key' => 'career.auto_promotion_enabled', 'value' => '0', 'type' => 'boolean', 'description' => 'Global toggle allowing automatic promotion in PromotionTargetService when explicitly enabled by Super Admin'],
                ['key' => 'career.downline_max_depth', 'value' => '', 'type' => 'string', 'description' => 'Maximum downline depth for team promotion contributions (blank = unlimited)'],
            ];

            foreach ($defaults as $setting) {
                $exists = DB::table('settings')->where('key', $setting['key'])->exists();
                if (! $exists) {
                    DB::table('settings')->insert([
                        'key' => $setting['key'],
                        'value' => $setting['value'],
                        'type' => $setting['type'],
                        'group' => 'career',
                        'description' => $setting['description'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }
}
