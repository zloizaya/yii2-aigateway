<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\Tests\Components;

use Zloizaya\Yii2AiGateway\services\CostCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Формула стоимости и разбор pricing_json.
 */
class CostCalculatorTest extends TestCase
{
    public function testCalculatesByFormulaPerMillion(): void
    {
        $calculator = new CostCalculator();
        $cost = $calculator->calculate(
            ['prompt_tokens' => 1_000_000, 'completion_tokens' => 500_000],
            ['price_in' => 100.0, 'price_out' => 200.0]
        );

        // 1e6/1e6 * 100 + 0.5e6/1e6 * 200 = 200
        $this->assertSame(200.0, $cost);
    }

    public function testSupportsAlternativePricingKeys(): void
    {
        $calculator = new CostCalculator();
        $cost = $calculator->calculate(
            ['prompt_tokens' => 250_000, 'completion_tokens' => 750_000],
            ['input' => 10, 'output' => 20]
        );

        $this->assertSame(17.5, $cost);
    }

    public function testCalculatesFromJson(): void
    {
        $calculator = new CostCalculator();
        $cost = $calculator->calculateFromJson(
            ['prompt_tokens' => 2_000_000, 'completion_tokens' => 1_000_000],
            '{"prompt":"3","completion":"6"}'
        );

        $this->assertSame(12.0, $cost);
    }

    public function testSupportsNestedPricingObject(): void
    {
        $calculator = new CostCalculator();
        $prices = $calculator->extractPrices(['pricing' => ['price_in' => 4, 'price_out' => 8]]);

        $this->assertSame([4.0, 8.0], $prices);
        $this->assertSame(6.0, $calculator->calculate(['prompt_tokens' => 500_000, 'completion_tokens' => 500_000], ['pricing' => ['price_in' => 4, 'price_out' => 8]]));
    }

    public function testMissingAndInvalidPricingGiveZero(): void
    {
        $calculator = new CostCalculator();

        $this->assertSame(0.0, $calculator->calculateFromJson(['prompt_tokens' => 1000, 'completion_tokens' => 1000], null));
        $this->assertSame(0.0, $calculator->calculateFromJson(['prompt_tokens' => 1000, 'completion_tokens' => 1000], 'not-json'));
        $this->assertSame(0.0, $calculator->calculate([], ['price_in' => 100, 'price_out' => 200]));
        $this->assertSame(0.0, $calculator->calculate(['prompt_tokens' => 1000], ['price_in' => 'abc']));
    }

    public function testSupportsInputOutputAliasesAndRounds(): void
    {
        $calculator = new CostCalculator();
        $cost = $calculator->calculate(
            ['input_tokens' => 1, 'output_tokens' => 1],
            ['price_in' => 1234.5678, 'price_out' => 1000]
        );

        // (1/1e6)*1234.5678 + (1/1e6)*1000 = 0.0022345678 → 0.002235
        $this->assertSame(0.002235, $cost);
    }
}
