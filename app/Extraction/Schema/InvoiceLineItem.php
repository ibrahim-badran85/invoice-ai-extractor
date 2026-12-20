<?php

namespace App\Extraction\Schema;

final readonly class InvoiceLineItem
{
    public function __construct(
        public string $description,
        public int $quantity,
        public int $unitPriceCents,
        public int $amountCents,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            description: (string) $data['description'],
            quantity: (int) $data['quantity'],
            unitPriceCents: (int) $data['unitPriceCents'],
            amountCents: (int) $data['amountCents'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unitPriceCents' => $this->unitPriceCents,
            'amountCents' => $this->amountCents,
        ];
    }
}
