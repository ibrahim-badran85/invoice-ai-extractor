<?php

namespace App\Ai\Support;

/**
 * Cost arithmetic in integer micro-dollars (1e-6 USD). No floats, so a
 * thousand documents add up exactly and a ceiling comparison is not a
 * floating-point guess.
 */
final readonly class CostCalculator
{
    public function __construct(
        private int $inputMicrosPerMillionTokens,
        private int $outputMicrosPerMillionTokens,
    ) {}

    /**
     * A deliberately crude estimate: four characters per token. It is used for
     * the worst-case check before a call, so over-estimating is the safe error.
     */
    public function estimatePromptTokens(string $text): int
    {
        return (int) ceil(max(1, strlen($text)) / 4);
    }

    /**
     * The most a call could cost: prompt tokens at the input price plus the
     * full output budget at the output price.
     */
    public function worstCaseMicros(int $promptTokens, int $maxOutputTokens): int
    {
        return $this->costMicros($promptTokens, $maxOutputTokens);
    }

    public function costMicros(int $promptTokens, int $completionTokens): int
    {
        return intdiv($promptTokens * $this->inputMicrosPerMillionTokens, 1_000_000)
            + intdiv($completionTokens * $this->outputMicrosPerMillionTokens, 1_000_000);
    }
}
