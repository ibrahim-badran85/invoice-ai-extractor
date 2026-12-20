<?php

namespace App\Extraction\Schema;

/**
 * Validates the extracted payload against the contract and, just as
 * importantly, against arithmetic the model cannot talk its way out of:
 * line amounts must equal quantity times unit price, the subtotal must be the
 * sum of the lines, and the total must be subtotal plus tax.
 */
final class InvoiceValidator
{
    /**
     * @return array<int, array{path: string, message: string}>
     */
    public function validate(mixed $data): array
    {
        if (! is_array($data)) {
            return [['path' => '$', 'message' => 'the payload must be a JSON object']];
        }

        $errors = [];

        foreach (['supplier', 'invoiceNumber', 'issuedAt', 'dueAt', 'currency'] as $field) {
            if (! isset($data[$field]) || ! is_string($data[$field])) {
                $errors[] = ['path' => $field, 'message' => 'is required and must be a string'];
            }
        }

        foreach (['subtotalCents', 'taxCents', 'totalCents'] as $field) {
            if (! isset($data[$field]) || ! is_int($data[$field])) {
                $errors[] = ['path' => $field, 'message' => 'is required and must be an integer number of minor units'];
            } elseif ($data[$field] < 0) {
                $errors[] = ['path' => $field, 'message' => 'must not be negative'];
            }
        }

        if (isset($data['supplier']) && is_string($data['supplier']) && trim($data['supplier']) === '') {
            $errors[] = ['path' => 'supplier', 'message' => 'must not be empty'];
        }

        if (isset($data['invoiceNumber']) && is_string($data['invoiceNumber']) && trim($data['invoiceNumber']) === '') {
            $errors[] = ['path' => 'invoiceNumber', 'message' => 'must not be empty'];
        }

        if (isset($data['issuedAt']) && is_string($data['issuedAt']) && ! $this->isDate($data['issuedAt'])) {
            $errors[] = ['path' => 'issuedAt', 'message' => 'must be a date in YYYY-MM-DD form'];
        }

        if (isset($data['dueAt']) && is_string($data['dueAt']) && $data['dueAt'] !== '' && ! $this->isDate($data['dueAt'])) {
            $errors[] = ['path' => 'dueAt', 'message' => 'must be a date in YYYY-MM-DD form'];
        }

        if (isset($data['currency']) && is_string($data['currency']) && preg_match('/^[A-Z]{3}$/', $data['currency']) !== 1) {
            $errors[] = ['path' => 'currency', 'message' => 'must be a three-letter ISO 4217 code in upper case'];
        }

        $items = $data['lineItems'] ?? null;

        if (! is_array($items) || $items === []) {
            $errors[] = ['path' => 'lineItems', 'message' => 'must contain at least one line item'];

            return $errors;
        }

        $itemsTotal = 0;

        foreach (array_values($items) as $index => $item) {
            $prefix = "lineItems.{$index}";

            if (! is_array($item)) {
                $errors[] = ['path' => $prefix, 'message' => 'must be an object'];

                continue;
            }

            if (! isset($item['description']) || ! is_string($item['description']) || trim($item['description']) === '') {
                $errors[] = ['path' => "{$prefix}.description", 'message' => 'must be a non-empty string'];
            }

            foreach (['quantity', 'unitPriceCents', 'amountCents'] as $field) {
                if (! isset($item[$field]) || ! is_int($item[$field])) {
                    $errors[] = ['path' => "{$prefix}.{$field}", 'message' => 'must be an integer'];
                }
            }

            if (is_int($item['quantity'] ?? null) && $item['quantity'] < 1) {
                $errors[] = ['path' => "{$prefix}.quantity", 'message' => 'must be at least 1'];
            }

            if (
                is_int($item['quantity'] ?? null)
                && is_int($item['unitPriceCents'] ?? null)
                && is_int($item['amountCents'] ?? null)
                && $item['amountCents'] !== $item['quantity'] * $item['unitPriceCents']
            ) {
                $errors[] = [
                    'path' => "{$prefix}.amountCents",
                    'message' => 'must equal quantity * unitPriceCents',
                ];
            }

            if (is_int($item['amountCents'] ?? null)) {
                $itemsTotal += $item['amountCents'];
            }
        }

        if (is_int($data['subtotalCents'] ?? null) && $itemsTotal !== $data['subtotalCents']) {
            $errors[] = [
                'path' => 'subtotalCents',
                'message' => 'must equal the sum of the line amounts',
            ];
        }

        if (
            is_int($data['subtotalCents'] ?? null)
            && is_int($data['taxCents'] ?? null)
            && is_int($data['totalCents'] ?? null)
            && $data['totalCents'] !== $data['subtotalCents'] + $data['taxCents']
        ) {
            $errors[] = [
                'path' => 'totalCents',
                'message' => 'must equal subtotalCents + taxCents',
            ];
        }

        return $errors;
    }

    private function isDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) !== 1) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }
}
