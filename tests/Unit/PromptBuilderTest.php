<?php

namespace Tests\Unit;

use App\Ai\Support\PromptBuilder;
use PHPUnit\Framework\TestCase;

class PromptBuilderTest extends TestCase
{
    public function test_the_prompt_carries_the_schema_and_the_document(): void
    {
        $request = (new PromptBuilder)->build('Invoice number: INV-1', 500);

        $this->assertStringContainsString('"invoiceNumber"', $request->systemPrompt);
        $this->assertStringContainsString('Invoice number: INV-1', $request->userPrompt);
        $this->assertSame(500, $request->maxOutputTokens);
    }

    public function test_the_repair_prompt_lists_the_validation_errors(): void
    {
        $builder = new PromptBuilder;
        $original = $builder->build('document text', 500);

        $repair = $builder->buildRepair($original, '{"totalCents": 1}', [
            ['path' => 'totalCents', 'message' => 'must equal subtotalCents + taxCents'],
        ]);

        $this->assertStringContainsString('totalCents: must equal subtotalCents + taxCents', $repair->userPrompt);
        $this->assertStringContainsString('{"totalCents": 1}', $repair->userPrompt);
    }
}
