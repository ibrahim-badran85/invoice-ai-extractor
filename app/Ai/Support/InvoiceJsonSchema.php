<?php

namespace App\Ai\Support;

/**
 * The contract the model has to answer in. It is sent twice: inside the prompt
 * as documentation, and to the provider as the response schema where the API
 * supports structured outputs. Structural validation happens here; the
 * arithmetic checks live in App\Extraction\Schema\InvoiceValidator.
 */
final class InvoiceJsonSchema
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => [
                'supplier',
                'invoiceNumber',
                'issuedAt',
                'dueAt',
                'currency',
                'subtotalCents',
                'taxCents',
                'totalCents',
                'lineItems',
            ],
            'properties' => [
                'supplier' => ['type' => 'string', 'description' => 'Legal name of the supplier'],
                'invoiceNumber' => ['type' => 'string'],
                'issuedAt' => ['type' => 'string', 'description' => 'Invoice date as YYYY-MM-DD'],
                'dueAt' => ['type' => 'string', 'description' => 'Payment due date as YYYY-MM-DD'],
                'currency' => ['type' => 'string', 'description' => 'ISO 4217 code, three letters'],
                'subtotalCents' => ['type' => 'integer', 'description' => 'Sum of line amounts, in minor units'],
                'taxCents' => ['type' => 'integer'],
                'totalCents' => ['type' => 'integer'],
                'lineItems' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['description', 'quantity', 'unitPriceCents', 'amountCents'],
                        'properties' => [
                            'description' => ['type' => 'string'],
                            'quantity' => ['type' => 'integer'],
                            'unitPriceCents' => ['type' => 'integer'],
                            'amountCents' => ['type' => 'integer'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
