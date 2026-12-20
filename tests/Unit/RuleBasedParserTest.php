<?php

namespace Tests\Unit;

use App\Extraction\Parsers\RuleBasedParser;
use PHPUnit\Framework\TestCase;

class RuleBasedParserTest extends TestCase
{
    public function test_it_reads_a_labelled_line_based_invoice(): void
    {
        $text = <<<'TEXT'
        Northwind Trading FZE
        Invoice
        Supplier: Northwind Trading FZE
        Invoice number: INV-2026-0031
        Invoice date: 2026-11-04
        Due date: 2026-12-04
        Currency: USD
        API integration package | 2 | 2,500.00 | 5,000.00
        Developer training workshop | 1 | 300.00 | 300.00
        Subtotal: 5,300.00
        Tax (11%): 583.00
        Total: 5,883.00
        TEXT;

        $parsed = (new RuleBasedParser)->parse($text);

        $this->assertSame('Northwind Trading FZE', $parsed['supplier']);
        $this->assertSame('INV-2026-0031', $parsed['invoiceNumber']);
        $this->assertSame('2026-11-04', $parsed['issuedAt']);
        $this->assertSame('2026-12-04', $parsed['dueAt']);
        $this->assertSame('USD', $parsed['currency']);
        $this->assertSame(530_000, $parsed['subtotalCents']);
        $this->assertSame(58_300, $parsed['taxCents']);
        $this->assertSame(588_300, $parsed['totalCents']);
        $this->assertCount(2, $parsed['lineItems']);
        $this->assertSame(250_000, $parsed['lineItems'][0]['unitPriceCents']);
    }

    public function test_it_normalises_day_first_dates(): void
    {
        $text = "Supplier: Cedar & Co\nInvoice #: INV-1\nIssued: 04/11/2026\nPayment due: 04.12.2026\nCurrency: USD\n";

        $parsed = (new RuleBasedParser)->parse($text);

        $this->assertSame('2026-11-04', $parsed['issuedAt']);
        $this->assertSame('2026-12-04', $parsed['dueAt']);
    }

    public function test_it_gives_up_rather_than_guessing_when_rows_wrap(): void
    {
        $text = <<<'TEXT'
        Harbourline Shipping Agency
        Supplier: Harbourline Shipping Agency
        Invoice number: INV-2026-0042
        Invoice date: 2026-11-28
        Due date: 2026-12-28
        Currency: USD
        Container handling and terminal charges for the Jebel Ali shipment
        2 1,450.00 2,900.00
        Documentation and bill of lading
        1 550.00 550.00
        Subtotal: 3,450.00
        Tax (11%): 379.50
        Total: 3,829.50
        TEXT;

        $parsed = (new RuleBasedParser)->parse($text);

        $this->assertSame([], $parsed['lineItems']);
    }
}
