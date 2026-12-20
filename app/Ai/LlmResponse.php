<?php

namespace App\Ai;

final readonly class LlmResponse
{
    public function __construct(
        public string $content,
        public int $promptTokens,
        public int $completionTokens,
        public int $latencyMs,
        public string $model,
    ) {}
}
