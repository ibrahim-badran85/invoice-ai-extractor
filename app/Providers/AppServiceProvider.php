<?php

namespace App\Providers;

use App\Ai\Contracts\LlmProvider;
use App\Ai\Providers\FixtureLlmProvider;
use App\Ai\Providers\OpenAiProvider;
use App\Ai\Support\CostCalculator;
use App\Ai\Support\PromptBuilder;
use App\Extraction\Contracts\PdfTextExtractor;
use App\Extraction\ExtractInvoice;
use App\Extraction\Parsers\RuleBasedParser;
use App\Extraction\Pdf\SmalotPdfTextExtractor;
use App\Extraction\Schema\InvoiceValidator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PdfTextExtractor::class, SmalotPdfTextExtractor::class);

        $this->app->bind(CostCalculator::class, fn ($app) => new CostCalculator(
            (int) $app['config']->get('ai.pricing.input_micros_per_million_tokens'),
            (int) $app['config']->get('ai.pricing.output_micros_per_million_tokens'),
        ));

        $this->app->bind(LlmProvider::class, function ($app) {
            $config = $app['config']->get('ai');

            return match ($config['provider']) {
                'openai' => new OpenAiProvider(
                    apiKey: (string) ($config['openai']['api_key'] ?? ''),
                    baseUrl: (string) $config['openai']['base_url'],
                    modelName: (string) $config['openai']['model'],
                    timeoutSeconds: (int) $config['timeout_seconds'],
                ),
                'fake' => new FixtureLlmProvider(base_path('eval/fixtures')),
                default => throw new InvalidArgumentException("Unknown LLM_PROVIDER [{$config['provider']}]"),
            };
        });

        $this->app->bind(ExtractInvoice::class, fn ($app) => new ExtractInvoice(
            pdf: $app->make(PdfTextExtractor::class),
            provider: $app->make(LlmProvider::class),
            prompts: $app->make(PromptBuilder::class),
            validator: $app->make(InvoiceValidator::class),
            rules: $app->make(RuleBasedParser::class),
            costs: $app->make(CostCalculator::class),
            logger: $app->make(LoggerInterface::class),
            maxOutputTokens: (int) $app['config']->get('ai.max_output_tokens'),
            maxCostMicros: (int) $app['config']->get('ai.max_cost_per_document_micros'),
        ));
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        RateLimiter::for('extract', function (Request $request) {
            return Limit::perMinute((int) config('ai.rate_limit_per_minute'))->by($request->ip());
        });
    }
}
