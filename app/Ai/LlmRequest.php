<?php

namespace App\Ai;

final readonly class LlmRequest
{
    /**
     * @param  array<string, mixed>  $jsonSchema
     */
    public function __construct(
        public string $systemPrompt,
        public string $userPrompt,
        public array $jsonSchema,
        public int $maxOutputTokens,
    ) {}

    public function promptText(): string
    {
        return $this->systemPrompt."\n".$this->userPrompt;
    }
}
