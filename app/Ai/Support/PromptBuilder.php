<?php

namespace App\Ai\Support;

use App\Ai\LlmRequest;

final class PromptBuilder
{
    private const MAX_DOCUMENT_CHARS = 12_000;

    public function build(string $documentText, int $maxOutputTokens): LlmRequest
    {
        $schema = json_encode(InvoiceJsonSchema::definition(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $system = <<<PROMPT
        You extract invoice data from the plain text of a PDF.
        Answer with a single JSON object and nothing else: no prose, no markdown fences.
        The object must match this JSON schema exactly:
        {$schema}

        Rules:
        - All money values are integers in minor units (cents). 12.34 becomes 1234.
        - Dates are YYYY-MM-DD. If a date is missing, use an empty string.
        - currency is the ISO 4217 code, three uppercase letters.
        - lineItems must contain every invoice line, in the order they appear.
        - amountCents is quantity multiplied by unitPriceCents for that line.
        - subtotalCents is the sum of the line amounts, and totalCents is
          subtotalCents plus taxCents. Do the arithmetic, do not copy a total
          that disagrees with the lines.
        PROMPT;

        $document = substr($documentText, 0, self::MAX_DOCUMENT_CHARS);

        $user = "Extract the invoice fields from this document text:\n\n---\n{$document}\n---";

        return new LlmRequest(
            systemPrompt: $system,
            userPrompt: $user,
            jsonSchema: InvoiceJsonSchema::definition(),
            maxOutputTokens: $maxOutputTokens,
        );
    }

    /**
     * The retry prompt: the first answer, plus exactly what was wrong with it.
     *
     * @param  array<int, array{path: string, message: string}>  $errors
     */
    public function buildRepair(LlmRequest $original, string $previousAnswer, array $errors): LlmRequest
    {
        $report = collect($errors)
            ->map(fn (array $error) => "- {$error['path']}: {$error['message']}")
            ->implode("\n");

        return new LlmRequest(
            systemPrompt: $original->systemPrompt,
            userPrompt: $original->userPrompt
                ."\n\nYour previous answer was rejected by validation:\n".$report
                ."\n\nPrevious answer:\n".substr($previousAnswer, 0, 4_000)
                ."\n\nReturn a corrected JSON object only.",
            jsonSchema: $original->jsonSchema,
            maxOutputTokens: $original->maxOutputTokens,
        );
    }
}
