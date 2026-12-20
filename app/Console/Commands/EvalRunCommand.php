<?php

namespace App\Console\Commands;

use App\Ai\Contracts\LlmProvider;
use App\Ai\Providers\FixtureLlmProvider;
use App\Ai\Providers\OpenAiProvider;
use App\Ai\Support\CostCalculator;
use App\Ai\Support\PromptBuilder;
use App\Extraction\Contracts\PdfTextExtractor;
use App\Extraction\ExtractInvoice;
use App\Extraction\Parsers\RuleBasedParser;
use App\Extraction\Schema\InvoiceValidator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Psr\Log\NullLogger;

/**
 * Runs the bundled evaluation set and reports field-level accuracy.
 *
 * The numbers in the README come from this command. With --provider=rules it
 * measures the fallback parser alone; with --provider=fake it measures the
 * whole pipeline against the scripted model answers in eval/fixtures; with
 * --provider=openai and a key it measures the real model.
 */
class EvalRunCommand extends Command
{
    protected $signature = 'eval:run {--provider=rules} {--json} {--limit=0}';

    protected $description = 'Run the evaluation set and report field-level accuracy, cost and latency.';

    private const FIELDS = [
        'supplier',
        'invoiceNumber',
        'issuedAt',
        'dueAt',
        'currency',
        'subtotalCents',
        'taxCents',
        'totalCents',
        'lineItemCount',
    ];

    public function handle(): int
    {
        $providerName = (string) $this->option('provider');
        $limit = (int) $this->option('limit');

        $paths = File::glob(base_path('eval/invoices/*.pdf'));
        sort($paths);

        if ($limit > 0) {
            $paths = array_slice($paths, 0, $limit);
        }

        if ($paths === []) {
            $this->error('No sample invoices found in eval/invoices. Run: php tools/make-samples.php');

            return self::FAILURE;
        }

        $validator = app(InvoiceValidator::class);
        $rules = app(RuleBasedParser::class);
        $pdf = app(PdfTextExtractor::class);
        $provider = $this->provider($providerName);
        $extractor = $provider === null ? null : $this->extractor($provider);

        $stats = array_fill_keys(self::FIELDS, ['correct' => 0, 'total' => 0]);
        $itemStats = [
            'description' => ['correct' => 0, 'total' => 0],
            'quantity' => ['correct' => 0, 'total' => 0],
            'unitPriceCents' => ['correct' => 0, 'total' => 0],
            'amountCents' => ['correct' => 0, 'total' => 0],
        ];

        $documents = [];
        $statusCounts = [];
        $costMicros = 0;
        $latencyMs = 0;
        $exact = 0;

        foreach ($paths as $path) {
            $number = basename($path, '.pdf');
            $expected = json_decode((string) File::get(base_path("eval/expected/{$number}.json")), true);
            $status = 'rules';
            $attempts = 0;

            if ($extractor === null) {
                $payload = $rules->parse($pdf->text($path));
                $valid = $validator->validate($payload) === [];
                $predicted = $valid ? $payload : null;
            } else {
                $result = $extractor->handle($path, $number.'.pdf', persist: false);
                $predicted = $result->fields?->toArray();
                $status = $result->status;
                $attempts = $result->attempts;
                $costMicros += $result->costMicros;
                $latencyMs += $result->latencyMs;
            }

            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;

            $documentCorrect = $predicted !== null;
            $fieldResults = [];

            foreach (self::FIELDS as $field) {
                $stats[$field]['total']++;

                $expectedValue = $field === 'lineItemCount'
                    ? count($expected['lineItems'])
                    : ($expected[$field] ?? null);
                $actualValue = $predicted === null
                    ? null
                    : ($field === 'lineItemCount' ? count($predicted['lineItems'] ?? []) : ($predicted[$field] ?? null));

                $isCorrect = $expectedValue === $actualValue;

                if ($isCorrect) {
                    $stats[$field]['correct']++;
                } else {
                    $documentCorrect = false;
                }

                $fieldResults[$field] = $isCorrect;
            }

            $expectedItems = $expected['lineItems'];
            $actualItems = $predicted['lineItems'] ?? [];

            foreach (['description', 'quantity', 'unitPriceCents', 'amountCents'] as $itemField) {
                foreach ($expectedItems as $index => $expectedItem) {
                    $itemStats[$itemField]['total']++;
                    $actualItem = $actualItems[$index] ?? null;

                    if (is_array($actualItem) && ($actualItem[$itemField] ?? null) === $expectedItem[$itemField]) {
                        $itemStats[$itemField]['correct']++;
                    } else {
                        $documentCorrect = false;
                    }
                }
            }

            if ($documentCorrect) {
                $exact++;
            }

            $documents[] = [
                'invoice' => $number,
                'status' => $status,
                'attempts' => $attempts,
                'exact' => $documentCorrect,
                'fields' => $fieldResults,
            ];
        }

        $summary = [
            'provider' => $providerName,
            'model' => $provider?->model() ?? 'rule-based',
            'documents' => count($paths),
            'exact_documents' => $exact,
            'exact_documents_pct' => round($exact / count($paths) * 100, 1),
            'field_accuracy_pct' => array_map(
                fn (array $counts) => $counts['total'] === 0 ? 0.0 : round($counts['correct'] / $counts['total'] * 100, 1),
                $stats,
            ),
            'line_item_field_accuracy_pct' => array_map(
                fn (array $counts) => $counts['total'] === 0 ? 0.0 : round($counts['correct'] / $counts['total'] * 100, 1),
                $itemStats,
            ),
            'status_counts' => $statusCounts,
            'average_cost_usd' => $extractor === null ? 0.0 : round(($costMicros / count($paths)) / 1_000_000, 6),
            'average_latency_ms' => $extractor === null ? 0 : (int) round($latencyMs / count($paths)),
        ];

        if ($this->option('json') === true) {
            $this->line((string) json_encode(['summary' => $summary, 'documents' => $documents], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Provider: %s (%s), %d documents',
            $summary['provider'],
            $summary['model'],
            $summary['documents'],
        ));
        $this->newLine();

        $rows = [];

        foreach ($summary['field_accuracy_pct'] as $field => $accuracy) {
            $rows[] = [$field, $stats[$field]['correct'].'/'.$stats[$field]['total'], $accuracy.'%'];
        }

        foreach ($summary['line_item_field_accuracy_pct'] as $field => $accuracy) {
            $rows[] = ['lineItems.*.'.$field, $itemStats[$field]['correct'].'/'.$itemStats[$field]['total'], $accuracy.'%'];
        }

        $this->table(['Field', 'Correct', 'Accuracy'], $rows);

        $this->line(sprintf(
            'Exact documents: %d/%d (%.1f%%)',
            $summary['exact_documents'],
            $summary['documents'],
            $summary['exact_documents_pct'],
        ));
        $this->line('Status: '.collect($statusCounts)->map(fn ($count, $status) => "{$status}={$count}")->implode(', '));

        if ($extractor !== null) {
            $this->line(sprintf(
                'Average cost per document: $%.6f, average latency: %d ms',
                $summary['average_cost_usd'],
                $summary['average_latency_ms'],
            ));
        }

        return self::SUCCESS;
    }

    private function provider(string $name): ?LlmProvider
    {
        return match ($name) {
            'rules' => null,
            'fake' => new FixtureLlmProvider(base_path('eval/fixtures')),
            'openai' => new OpenAiProvider(
                apiKey: (string) config('ai.openai.api_key'),
                baseUrl: (string) config('ai.openai.base_url'),
                modelName: (string) config('ai.openai.model'),
                timeoutSeconds: (int) config('ai.timeout_seconds'),
            ),
            default => throw new \InvalidArgumentException("Unknown provider [{$name}]; use rules, fake or openai."),
        };
    }

    private function extractor(LlmProvider $provider): ExtractInvoice
    {
        return new ExtractInvoice(
            pdf: app(PdfTextExtractor::class),
            provider: $provider,
            prompts: app(PromptBuilder::class),
            validator: app(InvoiceValidator::class),
            rules: app(RuleBasedParser::class),
            costs: app(CostCalculator::class),
            logger: new NullLogger,
            maxOutputTokens: (int) config('ai.max_output_tokens'),
            maxCostMicros: (int) config('ai.max_cost_per_document_micros'),
        );
    }
}
