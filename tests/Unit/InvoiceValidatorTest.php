<?php

namespace Tests\Unit;

use App\Extraction\Schema\InvoiceValidator;
use PHPUnit\Framework\TestCase;

class InvoiceValidatorTest extends TestCase
{
    private InvoiceValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->validator = new InvoiceValidator;
    }

    public function test_a_consistent_payload_is_valid(): void
    {
        $this->assertSame([], $this->validator->validate($this->payload()));
    }

    public function test_the_total_must_equal_subtotal_plus_tax(): void
    {
        $errors = $this->validator->validate([...$this->payload(), 'totalCents' => 1]);

        $this->assertSame('totalCents', $errors[0]['path']);
    }

    public function test_the_subtotal_must_equal_the_sum_of_the_lines(): void
    {
        $payload = $this->payload();
        $payload['subtotalCents'] = 1;
        $payload['totalCents'] = 1 + $payload['taxCents'];

        $errors = $this->validator->validate($payload);

        $this->assertContains('subtotalCents', array_column($errors, 'path'));
    }

    public function test_each_line_amount_must_equal_quantity_times_unit_price(): void
    {
        $payload = $this->payload();
        $payload['lineItems'][0]['amountCents'] = 99;
        $payload['subtotalCents'] = 99 + $payload['lineItems'][1]['amountCents'];
        $payload['totalCents'] = $payload['subtotalCents'] + $payload['taxCents'];

        $errors = $this->validator->validate($payload);

        $this->assertContains('lineItems.0.amountCents', array_column($errors, 'path'));
    }

    public function test_dates_must_be_real_iso_dates(): void
    {
        $errors = $this->validator->validate([...$this->payload(), 'issuedAt' => '2026-02-30']);

        $this->assertSame('issuedAt', $errors[0]['path']);
    }

    public function test_the_currency_must_be_three_upper_case_letters(): void
    {
        $errors = $this->validator->validate([...$this->payload(), 'currency' => 'usd']);

        $this->assertSame('currency', $errors[0]['path']);
    }

    public function test_at_least_one_line_item_is_required(): void
    {
        $payload = $this->payload();
        $payload['lineItems'] = [];
        $payload['subtotalCents'] = 0;
        $payload['taxCents'] = 0;
        $payload['totalCents'] = 0;

        $errors = $this->validator->validate($payload);

        $this->assertContains('lineItems', array_column($errors, 'path'));
    }

    public function test_a_non_array_payload_is_rejected(): void
    {
        $errors = $this->validator->validate('nope');

        $this->assertSame('$', $errors[0]['path']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'supplier' => 'Northwind Trading FZE',
            'invoiceNumber' => 'INV-2026-0031',
            'issuedAt' => '2026-11-04',
            'dueAt' => '2026-12-04',
            'currency' => 'USD',
            'subtotalCents' => 530_000,
            'taxCents' => 58_300,
            'totalCents' => 588_300,
            'lineItems' => [
                ['description' => 'API integration package', 'quantity' => 2, 'unitPriceCents' => 250_000, 'amountCents' => 500_000],
                ['description' => 'Developer training workshop', 'quantity' => 1, 'unitPriceCents' => 30_000, 'amountCents' => 30_000],
            ],
        ];
    }
}
