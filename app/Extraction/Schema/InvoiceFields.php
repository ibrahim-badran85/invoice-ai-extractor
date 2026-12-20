<?php

namespace App\Extraction\Schema;

final readonly class InvoiceFields
{
    /**
     * @param  array<int, InvoiceLineItem>  $lineItems
     */
    public function __construct(
        public string $supplier,
        public string $invoiceNumber,
        public string $issuedAt,
        public string $dueAt,
        public string $currency,
        public int $subtotalCents,
        public int $taxCents,
        public int $totalCents,
        public array $lineItems,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Already validated.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            supplier: (string) $data['supplier'],
            invoiceNumber: (string) $data['invoiceNumber'],
            issuedAt: (string) $data['issuedAt'],
            dueAt: (string) $data['dueAt'],
            currency: (string) $data['currency'],
            subtotalCents: (int) $data['subtotalCents'],
            taxCents: (int) $data['taxCents'],
            totalCents: (int) $data['totalCents'],
            lineItems: array_map(
                fn (array $item) => InvoiceLineItem::fromArray($item),
                array_values($data['lineItems']),
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'supplier' => $this->supplier,
            'invoiceNumber' => $this->invoiceNumber,
            'issuedAt' => $this->issuedAt,
            'dueAt' => $this->dueAt,
            'currency' => $this->currency,
            'subtotalCents' => $this->subtotalCents,
            'taxCents' => $this->taxCents,
            'totalCents' => $this->totalCents,
            'lineItems' => array_map(fn (InvoiceLineItem $item) => $item->toArray(), $this->lineItems),
        ];
    }
}
