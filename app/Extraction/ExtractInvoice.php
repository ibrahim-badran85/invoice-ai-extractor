<?php

namespace App\Extraction;

use App\Ai\Contracts\LlmProvider;
use App\Ai\Exceptions\CostCeilingExceeded;
use App\Ai\Exceptions\ProviderUnavailable;
use App\Ai\Support\CostCalculator;
use App\Ai\Support\PromptBuilder;
use App\Extraction\Contracts\PdfTextExtractor;
use App\Extraction\Exceptions\NoTextLayer;
use App\Extraction\Parsers\RuleBasedParser;
use App\Extraction\Schema\InvoiceFields;
use App\Extraction\Schema\InvoiceValidator;
use App\Models\ExtractionRun;
use Psr\Log\LoggerInterface;

/**
 * One document in, validated fields out.
 *
 *   1. read the text layer
 *   2. check the worst-case cost of the call against the per-document ceiling
 *   3. ask the model, validate the answer against schema and arithmetic
 *   4. if it fails, ask once more with the validation errors fed back
 *   5. if it still fails, or the provider is down, use the rule-based parser
 *   6. record the run: tokens, cost, latency, attempts, status
 *
 * Nothing is returned to a caller that has not passed validation.
 */
final readonly class ExtractInvoice
{
    public function __construct(
        private PdfTextExtractor $pdf,
        private LlmProvider $provider,
        private PromptBuilder $prompts,
        private InvoiceValidator $validator,
        private RuleBasedParser $rules,
        private CostCalculator $costs,
        private LoggerInterface $logger,
        private int $maxOutputTokens,
        private int $maxCostMicros,
    ) {}

    public function handle(string $absolutePath, string $originalFilename, bool $persist = true): ExtractionResult
    {
        $text = $this->pdf->text($absolutePath);

        if ($text === '') {
            throw new NoTextLayer('The PDF has no text layer. Scanned documents need OCR before extraction.');
        }

        $request = $this->prompts->build($text, $this->maxOutputTokens);
        $this->assertBudget($request->promptText(), 0);

        $attempts = 0;
        $promptTokens = 0;
        $completionTokens = 0;
        $costMicros = 0;
        $latencyMs = 0;
        $errors = [];
        $warnings = [];
        $fields = null;
        $status = ExtractionRun::STATUS_FAILED;
        $source = 'none';
        $previousAnswer = null;

        try {
            $response = $this->provider->complete($request);
            $attempts++;
            $promptTokens += $response->promptTokens;
            $completionTokens += $response->completionTokens;
            $costMicros += $this->costs->costMicros($response->promptTokens, $response->completionTokens);
            $latencyMs += $response->latencyMs;

            $payload = $this->decode($response->content);
            $errors = $payload === null
                ? [['path' => '$', 'message' => 'the response was not valid JSON']]
                : $this->validator->validate($payload);

            if ($errors === [] && $payload !== null) {
                $fields = InvoiceFields::fromArray($payload);
                $status = ExtractionRun::STATUS_EXTRACTED;
                $source = 'llm';
            } else {
                $previousAnswer = $response->content;
            }
        } catch (ProviderUnavailable $error) {
            $warnings[] = 'provider unavailable: '.$error->getMessage();
        }

        if ($fields === null && $previousAnswer !== null) {
            $repair = $this->prompts->buildRepair($request, $previousAnswer, $errors);

            try {
                $this->assertBudget($repair->promptText(), $costMicros);

                $response = $this->provider->complete($repair);
                $attempts++;
                $promptTokens += $response->promptTokens;
                $completionTokens += $response->completionTokens;
                $costMicros += $this->costs->costMicros($response->promptTokens, $response->completionTokens);
                $latencyMs += $response->latencyMs;

                $payload = $this->decode($response->content);
                $retryErrors = $payload === null
                    ? [['path' => '$', 'message' => 'the response was not valid JSON']]
                    : $this->validator->validate($payload);

                if ($retryErrors === [] && $payload !== null) {
                    $fields = InvoiceFields::fromArray($payload);
                    $status = ExtractionRun::STATUS_REPAIRED;
                    $source = 'llm_repaired';
                } else {
                    $errors = $retryErrors;
                }
            } catch (CostCeilingExceeded $error) {
                $warnings[] = 'repair attempt skipped: '.$error->getMessage();
            } catch (ProviderUnavailable $error) {
                $warnings[] = 'provider unavailable on retry: '.$error->getMessage();
            }
        }

        if ($fields === null) {
            $fallback = $this->rules->parse($text);
            $fallbackErrors = $this->validator->validate($fallback);

            if ($fallbackErrors === []) {
                $fields = InvoiceFields::fromArray($fallback);
                $status = ExtractionRun::STATUS_FALLBACK;
                $source = 'rules';
                $warnings[] = 'the model did not produce a valid answer, so the rule-based parser was used';
            } else {
                $errors = array_merge($errors, $fallbackErrors);
            }
        }

        $result = new ExtractionResult(
            status: $status,
            source: $source,
            fields: $fields,
            errors: $errors,
            warnings: $warnings,
            attempts: $attempts,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            costMicros: $costMicros,
            latencyMs: $latencyMs,
            provider: $this->provider->name(),
            model: $this->provider->model(),
        );

        if ($persist) {
            $result->runId = $this->persist($result, $absolutePath, $originalFilename)->id;
        }

        $this->logger->info('invoice extraction finished', [
            'document_hash' => hash_file('sha256', $absolutePath),
            'status' => $result->status,
            'source' => $result->source,
            'provider' => $result->provider,
            'model' => $result->model,
            'attempts' => $result->attempts,
            'prompt_tokens' => $result->promptTokens,
            'completion_tokens' => $result->completionTokens,
            'cost_micros' => $result->costMicros,
            'latency_ms' => $result->latencyMs,
        ]);

        return $result;
    }

    /**
     * Refuses to start a call whose worst case would break the ceiling, and
     * refuses to retry when the retry could not fit either.
     */
    private function assertBudget(string $promptText, int $alreadySpent): void
    {
        $promptTokens = $this->costs->estimatePromptTokens($promptText);
        $worstCase = $this->costs->worstCaseMicros($promptTokens, $this->maxOutputTokens);

        if ($alreadySpent + $worstCase > $this->maxCostMicros) {
            throw new CostCeilingExceeded(sprintf(
                'worst-case cost of %d micro-dollars would exceed the per-document ceiling of %d',
                $alreadySpent + $worstCase,
                $this->maxCostMicros,
            ));
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decode(string $content): ?array
    {
        $trimmed = trim($content);

        if (str_starts_with($trimmed, '```')) {
            $trimmed = (string) preg_replace('/^```[a-zA-Z]*\s*|\s*```$/', '', $trimmed);
        }

        $decoded = json_decode(trim($trimmed), true);

        return is_array($decoded) ? $decoded : null;
    }

    private function persist(ExtractionResult $result, string $absolutePath, string $originalFilename): ExtractionRun
    {
        return ExtractionRun::create([
            'document_hash' => hash_file('sha256', $absolutePath),
            'original_filename' => $originalFilename,
            'status' => $result->status,
            'source' => $result->source,
            'provider' => $result->provider,
            'model' => $result->model,
            'attempts' => $result->attempts,
            'prompt_tokens' => $result->promptTokens,
            'completion_tokens' => $result->completionTokens,
            'cost_micros' => $result->costMicros,
            'latency_ms' => $result->latencyMs,
            'fields' => $result->fields?->toArray(),
            'validation_errors' => $result->errors === [] ? null : $result->errors,
        ]);
    }
}
