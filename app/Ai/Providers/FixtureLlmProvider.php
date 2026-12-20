<?php

namespace App\Ai\Providers;

use App\Ai\Contracts\LlmProvider;
use App\Ai\Exceptions\ProviderUnavailable;
use App\Ai\LlmRequest;
use App\Ai\LlmResponse;

/**
 * The provider you get with LLM_PROVIDER=fake.
 *
 * It answers from recorded fixtures in eval/fixtures, keyed by the invoice
 * number it finds in the prompt. Each fixture holds the sequence of answers a
 * model gave for that document, including the ones that failed validation, so
 * the repair path can be exercised without a key. Any document without a
 * fixture raises ProviderUnavailable, which is the same path a real outage
 * takes: the extractor falls back to the rule-based parser.
 */
final class FixtureLlmProvider implements LlmProvider
{
    /** @var array<string, int> */
    private array $cursors = [];

    public function __construct(
        private readonly string $fixtureDirectory,
        private readonly string $modelName = 'fixture-model',
    ) {}

    public function name(): string
    {
        return 'fake';
    }

    public function model(): string
    {
        return $this->modelName;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $invoiceNumber = $this->detectInvoiceNumber($request->promptText());

        if ($invoiceNumber === null) {
            throw new ProviderUnavailable('no invoice number found in the prompt');
        }

        $path = $this->fixtureDirectory.'/'.$invoiceNumber.'.json';

        if (! is_file($path)) {
            throw new ProviderUnavailable("no fixture for invoice {$invoiceNumber}");
        }

        $fixture = json_decode((string) file_get_contents($path), true);

        if (! is_array($fixture) || ! isset($fixture['attempts']) || ! is_array($fixture['attempts'])) {
            throw new ProviderUnavailable("fixture for {$invoiceNumber} is malformed");
        }

        $index = $this->cursors[$invoiceNumber] ?? 0;
        $attempt = $fixture['attempts'][$index] ?? null;

        if ($attempt === null) {
            throw new ProviderUnavailable("fixture for {$invoiceNumber} has no attempt {$index}");
        }

        $this->cursors[$invoiceNumber] = $index + 1;

        return new LlmResponse(
            content: (string) ($attempt['content'] ?? ''),
            promptTokens: (int) ($attempt['promptTokens'] ?? 0),
            completionTokens: (int) ($attempt['completionTokens'] ?? 0),
            latencyMs: (int) ($attempt['latencyMs'] ?? 0),
            model: $this->modelName,
        );
    }

    private function detectInvoiceNumber(string $prompt): ?string
    {
        if (preg_match('/\b[A-Z]{2,4}[-\s]?\d{4}[-\s]?\d{2,6}\b/', $prompt, $matches) === 1) {
            return preg_replace('/\s+/', '-', $matches[0]);
        }

        return null;
    }
}
