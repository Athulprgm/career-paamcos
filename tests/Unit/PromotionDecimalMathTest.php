<?php

namespace Tests\Unit;

use App\Services\PromotionTargetService;
use PHPUnit\Framework\TestCase;

class PromotionDecimalMathTest extends TestCase
{
    public function test_weighted_credit_uses_exact_bcmath_precision(): void
    {
        $service = new PromotionTargetService;

        $this->assertSame('40000.00', $service->calculateWeightedCredit('100000.00', '40.0000'));
        $this->assertSame('20000.00', $service->calculateWeightedCredit('100000.00', '20'));
        $this->assertSame('45000.00', $service->calculateWeightedCredit('50000.00', '90'));
        $this->assertSame('33333.30', $service->calculateWeightedCredit('100000.00', '33.3333'));
        $this->assertSame('33333.33', $service->calculateWeightedCredit('100000.00', '33.333333'));
        $this->assertSame('0.00', $service->calculateWeightedCredit('100000.00', '0'));
        $this->assertSame('0.00', $service->calculateWeightedCredit('0.00', '80'));
    }

    public function test_percentage_calculation_and_half_up_rounding(): void
    {
        $service = new PromotionTargetService;

        $this->assertSame('45.0000', $service->calculatePercentage('225000.00', '500000.00'));
        $this->assertSame('33.3333', $service->calculatePercentage('100.00', '300.00'));
        $this->assertSame('0.0000', $service->calculatePercentage('5000.00', '0.00'));
        $this->assertSame('12.35', $service->roundDecimal('12.345', 2));
        $this->assertSame('-12.35', $service->roundDecimal('-12.345', 2));
    }

    public function test_composition_minimum_and_exact_modes_without_float_drift(): void
    {
        $service = new PromotionTargetService;

        $minMet = $service->evaluateComposition(
            requiredTarget: '500000.00',
            fdActual: '400000.00',
            fdWeighted: '450000.00',
            rdActual: '50000.00',
            rdWeighted: '50000.00',
            fdPct: '90.00',
            rdPct: '10.00',
            enabled: true,
            basis: 'weighted',
            mode: 'minimum'
        );
        $this->assertTrue($minMet['fd_met']);
        $this->assertTrue($minMet['rd_met']);
        $this->assertTrue($minMet['composition_met']);

        $exactPass = $service->evaluateComposition(
            requiredTarget: '100000.00',
            fdActual: '90000.00',
            fdWeighted: '90000.00',
            rdActual: '10000.00',
            rdWeighted: '10000.00',
            fdPct: '90.00',
            rdPct: '10.00',
            enabled: true,
            basis: 'weighted',
            mode: 'exact'
        );
        $this->assertTrue($exactPass['composition_met']);

        $exactFail = $service->evaluateComposition(
            requiredTarget: '100000.00',
            fdActual: '80000.00',
            fdWeighted: '80000.00',
            rdActual: '20000.00',
            rdWeighted: '20000.00',
            fdPct: '90.00',
            rdPct: '10.00',
            enabled: true,
            basis: 'weighted',
            mode: 'exact'
        );
        $this->assertFalse($exactFail['composition_met']);

        $disabled = $service->evaluateComposition(
            requiredTarget: '100000.00',
            fdActual: '100000.00',
            fdWeighted: '100000.00',
            rdActual: '0.00',
            rdWeighted: '0.00',
            fdPct: '90.00',
            rdPct: '10.00',
            enabled: false,
            basis: 'weighted',
            mode: 'minimum'
        );
        $this->assertTrue($disabled['composition_met']);
    }
}
