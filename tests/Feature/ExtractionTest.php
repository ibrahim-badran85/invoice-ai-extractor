<?php

namespace Tests\Feature;

use App\Ai\Contracts\LlmProvider;
use App\Ai\Exceptions\ProviderUnavailable;
use App\Ai\Providers\FakeLlmProvider;
use App\Models\ExtractionRun;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExtractionTest extends TestCase
{
    use RefreshDatabase;

    private FakeLlmProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->provider = new FakeLlmProvider;
        $this->app->instance(LlmProvider::class, $this->provider);
    }

    public function test_it_extracts_fields_from_a_valid_model_answer(): void
    {
        $this->provider->willRespondWith(json_encode($this->expected('INV-2026-0031')));

        $response = $this->post('/api/extract', ['document' => $this->pdf()]);

        $response->assertOk()
            ->assertJsonPath('data.status', ExtractionRun::STATUS_EXTRACTED)
            ->assertJsonPath('data.source', 'llm')
            ->assertJsonPath('data.fields.invoiceNumber', 'INV-2026-0031')
            ->assertJsonPath('data.fields.supplier', 'Northwind Trading FZE')
            ->assertJsonPath('data.fields.totalCents', 588300)
            ->assertJsonPath('data.fields.lineItems.0.description', 'API integration package')
            ->assertJsonPath('data.meta.attempts', 1)
            ->assertJsonPath('data.meta.prompt_tokens', 900)
            ->assertJsonPath('data.meta.cost_usd', 0.000255);

        $this->assertSame(1, ExtractionRun::query()->count());
        $this->assertDatabaseHas('extraction_runs', [
            'status' => ExtractionRun::STATUS_EXTRACTED,
            'source' => 'llm',
            'attempts' => 1,
            'original_filename' => 'INV-2026-0031.pdf',
        ]);
    }

    public function test_it_retries_once_with_the_validation_errors_when_the_answer_is_not_json(): void
    {
        $this->provider
            ->willRespondWith('I am sorry, I cannot read this document.')
            ->willRespondWith(json_encode($this->expected('INV-2026-0031')));

        $response = $this->post('/api/extract', ['document' => $this->pdf()]);

        $response->assertOk()
            ->assertJsonPath('data.status', ExtractionRun::STATUS_REPAIRED)
            ->assertJsonPath('data.source', 'llm_repaired')
            ->assertJsonPath('data.meta.attempts', 2);

        $requests = $this->provider->requests();
        $this->assertCount(2, $requests);
        $this->assertStringContainsString('Your previous answer was rejected by validation', $requests[1]->userPrompt);
        $this->assertStringContainsString('the response was not valid JSON', $requests[1]->userPrompt);
    }

    public function test_it_feeds_arithmetic_errors_back_before_giving_up_on_the_model(): void
    {
        $wrongTotal = $this->expected('INV-2026-0031');
        $wrongTotal['totalCents'] = 1;

        $this->provider
            ->willRespondWith(json_encode($wrongTotal))
            ->willRespondWith(json_encode($this->expected('INV-2026-0031')));

        $response = $this->post('/api/extract', ['document' => $this->pdf()]);

        $response->assertOk()->assertJsonPath('data.status', ExtractionRun::STATUS_REPAIRED);

        $requests = $this->provider->requests();
        $this->assertStringContainsString('totalCents: must equal subtotalCents + taxCents', $requests[1]->userPrompt);
    }

    public function test_it_falls_back_to_the_rule_parser_when_both_answers_are_invalid(): void
    {
        $wrongTotal = $this->expected('INV-2026-0031');
        $wrongTotal['totalCents'] = 1;

        $this->provider
            ->willRespondWith(json_encode($wrongTotal))
            ->willRespondWith(json_encode($wrongTotal));

        $response = $this->post('/api/extract', ['document' => $this->pdf()]);

        $response->assertOk()
            ->assertJsonPath('data.status', ExtractionRun::STATUS_FALLBACK)
            ->assertJsonPath('data.source', 'rules')
            ->assertJsonPath('data.fields.invoiceNumber', 'INV-2026-0031')
            ->assertJsonPath('data.fields.totalCents', 588300);

        $this->assertNotEmpty($response->json('data.warnings'));
    }

    public function test_it_falls_back_when_the_provider_is_down(): void
    {
        $this->provider->willFailWith(new ProviderUnavailable('connection timed out'));

        $response = $this->post('/api/extract', ['document' => $this->pdf()]);

        $response->assertOk()
            ->assertJsonPath('data.status', ExtractionRun::STATUS_FALLBACK)
            ->assertJsonPath('data.source', 'rules')
            ->assertJsonPath('data.fields.supplier', 'Northwind Trading FZE');

        $this->assertStringContainsString(
            'provider unavailable',
            implode(' ', $response->json('data.warnings')),
        );
    }

    public function test_it_returns_422_when_neither_the_model_nor_the_rules_produce_valid_data(): void
    {
        // A layout the rule-based parser cannot read: the item rows wrap.
        $this->provider
            ->willRespondWith('not json at all')
            ->willRespondWith('{"supplier": "Harbourline Shipping Agency"}');

        $response = $this->post('/api/extract', ['document' => $this->pdf('INV-2026-0042')]);

        $response->assertStatus(422)->assertJsonPath('error', 'extraction_failed');

        $this->assertNotEmpty($response->json('errors'));
        $this->assertDatabaseHas('extraction_runs', ['status' => ExtractionRun::STATUS_FAILED]);
    }

    public function test_it_refuses_to_spend_more_than_the_per_document_ceiling(): void
    {
        config(['ai.max_cost_per_document_micros' => 1]);

        $response = $this->post('/api/extract', ['document' => $this->pdf()]);

        $response->assertStatus(422)->assertJsonPath('error', 'cost_ceiling_exceeded');

        $this->assertCount(0, $this->provider->requests(), 'the provider must not be called at all');
    }

    public function test_it_rejects_a_document_without_a_text_layer(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'blank').'.pdf';
        $dompdf = new Dompdf(['isRemoteEnabled' => false]);
        $dompdf->loadHtml('<html><body><div style="width:80px;height:80px;background:#ccc;"></div></body></html>');
        $dompdf->render();
        file_put_contents($path, $dompdf->output());

        $response = $this->post('/api/extract', [
            'document' => new UploadedFile($path, 'scan.pdf', 'application/pdf', null, true),
        ]);

        $response->assertStatus(422)->assertJsonPath('error', 'no_text_layer');
        $this->assertCount(0, $this->provider->requests());
    }

    public function test_it_rejects_a_non_pdf_upload(): void
    {
        $response = $this->post('/api/extract', [
            'document' => UploadedFile::fake()->create('invoice.txt', 4, 'text/plain'),
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('document');
    }

    public function test_it_rate_limits_extraction_requests(): void
    {
        config(['ai.rate_limit_per_minute' => 2]);

        $this->provider
            ->willRespondWith(json_encode($this->expected('INV-2026-0031')))
            ->willRespondWith(json_encode($this->expected('INV-2026-0031')));

        $this->post('/api/extract', ['document' => $this->pdf()])->assertOk();
        $this->post('/api/extract', ['document' => $this->pdf()])->assertOk();
        $this->post('/api/extract', ['document' => $this->pdf()])->assertStatus(429);
    }

    public function test_the_evaluation_command_reports_accuracy(): void
    {
        $this->artisan('eval:run', ['--provider' => 'rules'])
            ->expectsOutputToContain('Exact documents')
            ->assertExitCode(0);
    }

    /**
     * @return array<string, mixed>
     */
    private function expected(string $number): array
    {
        return json_decode((string) file_get_contents(base_path("eval/expected/{$number}.json")), true);
    }

    private function pdf(string $number = 'INV-2026-0031'): UploadedFile
    {
        return new UploadedFile(
            base_path("eval/invoices/{$number}.pdf"),
            "{$number}.pdf",
            'application/pdf',
            null,
            true,
        );
    }
}
