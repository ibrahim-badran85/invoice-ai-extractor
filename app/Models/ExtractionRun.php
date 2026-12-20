<?php

namespace App\Models;

use Database\Factories\ExtractionRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExtractionRun extends Model
{
    /** @use HasFactory<ExtractionRunFactory> */
    use HasFactory;

    public const STATUS_EXTRACTED = 'extracted';

    public const STATUS_REPAIRED = 'repaired';

    public const STATUS_FALLBACK = 'fallback';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'document_hash',
        'original_filename',
        'status',
        'source',
        'provider',
        'model',
        'attempts',
        'prompt_tokens',
        'completion_tokens',
        'cost_micros',
        'latency_ms',
        'fields',
        'validation_errors',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'cost_micros' => 'integer',
            'latency_ms' => 'integer',
            'fields' => 'array',
            'validation_errors' => 'array',
        ];
    }

    public function costUsd(): float
    {
        return $this->cost_micros / 1_000_000;
    }
}
