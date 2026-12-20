<?php

namespace App\Extraction\Parsers;

/**
 * The fallback. It reads the same document text with regular expressions and
 * no model at all, which is worse on messy layouts but costs nothing and never
 * goes down. Whatever it returns still has to pass InvoiceValidator, so a bad
 * guess is a failed extraction rather than a plausible-looking wrong answer.
 */
final class RuleBasedParser
{
    private const CURRENCIES = ['USD', 'EUR', 'GBP', 'AED', 'SAR', 'LBP', 'CAD', 'AUD', 'JPY', 'CHF'];

    /**
     * @return array<string, mixed>
     */
    public function parse(string $text): array
    {
        $lines = $this->lines($text);
        $items = $this->lineItems($lines);

        $subtotal = $this->amount($text, ['subtotal', 'sub total', 'net amount', 'net']);
        $tax = $this->amount($text, ['tax', 'vat']);
        $total = $this->amount($text, ['total', 'amount due', 'grand total']);

        if ($subtotal === null) {
            $subtotal = array_sum(array_map(fn (array $item) => $item['amountCents'], $items));
        }

        $tax ??= 0;
        $total ??= $subtotal + $tax;

        return [
            'supplier' => $this->supplier($lines) ?? '',
            'invoiceNumber' => $this->invoiceNumber($text) ?? '',
            'issuedAt' => $this->date($text, ['invoice date', 'issue date', 'issued', 'date']) ?? '',
            'dueAt' => $this->date($text, ['due date', 'payment due', 'due']) ?? '',
            'currency' => $this->currency($text) ?? '',
            'subtotalCents' => $subtotal,
            'taxCents' => $tax,
            'totalCents' => $total,
            'lineItems' => $items,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function lines(string $text): array
    {
        $lines = array_map('trim', preg_split('/\n+/', $text) ?: []);

        return array_values(array_filter($lines, fn (string $line) => $line !== ''));
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function supplier(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/^(?:supplier|vendor|bill(?:ed)? from|from)\s*:\s*(.+)$/i', $line, $matches) === 1) {
                return trim($matches[1]);
            }
        }

        return null;
    }

    private function invoiceNumber(string $text): ?string
    {
        $pattern = '/(?:invoice\s*(?:number|no\.?|#)?|inv)\s*[:#]?\s*(?=[A-Z0-9\-\/]*\d)([A-Z0-9][A-Z0-9\-\/]{2,30})/i';

        if (preg_match($pattern, $text, $matches) === 1) {
            return strtoupper(trim($matches[1]));
        }

        return null;
    }

    /**
     * @param  array<int, string>  $labels
     */
    private function date(string $text, array $labels): ?string
    {
        foreach ($labels as $label) {
            $pattern = '/(?:'.preg_quote($label, '/').')\s*:?\s*(\d{4}-\d{2}-\d{2}|\d{1,2}[\/.]\d{1,2}[\/.]\d{4})/i';

            if (preg_match($pattern, $text, $matches) === 1) {
                return $this->normaliseDate($matches[1]);
            }
        }

        return null;
    }

    private function normaliseDate(string $value): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) === 1) {
            return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]) ? $value : null;
        }

        if (preg_match('/^(\d{1,2})[\/.](\d{1,2})[\/.](\d{4})$/', $value, $matches) === 1) {
            // Day-first, which is how the sample invoices are written.
            return checkdate((int) $matches[2], (int) $matches[1], (int) $matches[3])
                ? sprintf('%04d-%02d-%02d', $matches[3], $matches[2], $matches[1])
                : null;
        }

        return null;
    }

    private function currency(string $text): ?string
    {
        foreach (self::CURRENCIES as $currency) {
            if (preg_match('/\b'.$currency.'\b/', $text) === 1) {
                return $currency;
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $labels
     */
    private function amount(string $text, array $labels): ?int
    {
        foreach ($labels as $label) {
            $pattern = '/(?<![a-z])(?:'.preg_quote($label, '/').')\s*(?:\([^)]*\))?\s*:?\s*([0-9][0-9,]*\.\d{2})/i';

            if (preg_match($pattern, $text, $matches) === 1) {
                return $this->toCents($matches[1]);
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $lines
     * @return array<int, array{description: string, quantity: int, unitPriceCents: int, amountCents: int}>
     */
    private function lineItems(array $lines): array
    {
        $items = [];

        foreach ($lines as $line) {
            if (preg_match('/description|qty|quantity/i', $line) === 1 && preg_match('/amount|total/i', $line) === 1) {
                continue; // table header
            }

            $matched = preg_match(
                '/^(.+?)\s*(?:\||\t+|\s{2,})\s*(\d{1,4})\s*(?:\||\t+|\s{2,})\s*([0-9][0-9,]*\.\d{2})\s*(?:\||\s+)\s*([0-9][0-9,]*\.\d{2})$/',
                $line,
                $matches,
            );

            if ($matched !== 1) {
                continue;
            }

            $items[] = [
                'description' => trim($matches[1]),
                'quantity' => (int) $matches[2],
                'unitPriceCents' => $this->toCents($matches[3]),
                'amountCents' => $this->toCents($matches[4]),
            ];
        }

        return $items;
    }

    private function toCents(string $value): int
    {
        $normalised = str_replace(',', '', $value);
        [$whole, $fraction] = array_pad(explode('.', $normalised, 2), 2, '0');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
