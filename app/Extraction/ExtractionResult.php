<?php

namespace App\Extraction;

use App\Extraction\Schema\InvoiceFields;

final class ExtractionResult
{
    /**
     * @param  array<int, array{path: string, message: string}>  $errors
     * @param  array<int, string>  $warnings
     */
    /** Set when the run was persisted, so the API can point at the record. */
    public ?int $runId = null;

    public function __construct(
        public string $status,
        public string $source,
        public ?InvoiceFields $fields,
        public array $errors,
        public array $warnings,
        public int $attempts,
        public int $promptTokens,
        public int $completionTokens,
        public int $costMicros,
        public int $latencyMs,
        public string $provider,
        public string $model,
    ) {}

    public function succeeded(): bool
    {
        return $this->fields !== null;
    }

    public function costUsd(): float
    {
        return $this->costMicros / 1_000_000;
    }
}
