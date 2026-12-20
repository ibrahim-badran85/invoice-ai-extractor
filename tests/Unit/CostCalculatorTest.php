<?php

namespace Tests\Unit;

use App\Ai\Support\CostCalculator;
use PHPUnit\Framework\TestCase;

class CostCalculatorTest extends TestCase
{
    private CostCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new CostCalculator(
            inputMicrosPerMillionTokens: 150_000,
            outputMicrosPerMillionTokens: 600_000,
        );
    }

    public function test_it_estimates_prompt_tokens_at_four_characters_each(): void
    {
        $this->assertSame(250, $this->calculator->estimatePromptTokens(str_repeat('a', 1_000)));
        $this->assertSame(1, $this->calculator->estimatePromptTokens(''));
    }

    public function test_it_prices_tokens_in_integer_micro_dollars(): void
    {
        // 1M input tokens at $0.15/M and 1M output tokens at $0.60/M.
        $this->assertSame(750_000, $this->calculator->costMicros(1_000_000, 1_000_000));
        $this->assertSame(255, $this->calculator->costMicros(900, 200));
        $this->assertSame(0, $this->calculator->costMicros(0, 0));
    }

    public function test_the_worst_case_assumes_the_whole_output_budget_is_spent(): void
    {
        $this->assertSame(
            $this->calculator->costMicros(1_000, 1_200),
            $this->calculator->worstCaseMicros(1_000, 1_200),
        );
    }
}
