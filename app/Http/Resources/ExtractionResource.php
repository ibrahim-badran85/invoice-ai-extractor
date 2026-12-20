<?php

namespace App\Http\Resources;

use App\Extraction\ExtractionResult;
use App\Models\ExtractionRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExtractionRun
 */
class ExtractionResource extends JsonResource
{
    public static function fromResult(ExtractionResult $result, ?ExtractionRun $run): self
    {
        return new self((object) [
            'result' => $result,
            'run' => $run,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ExtractionResult $result */
        $result = $this->result;
        /** @var ExtractionRun|null $run */
        $run = $this->run;

        return [
            'run_id' => $run?->id,
            'status' => $result->status,
            'source' => $result->source,
            'fields' => $result->fields?->toArray(),
            'warnings' => $result->warnings,
            'errors' => $result->errors,
            'meta' => [
                'provider' => $result->provider,
                'model' => $result->model,
                'attempts' => $result->attempts,
                'prompt_tokens' => $result->promptTokens,
                'completion_tokens' => $result->completionTokens,
                'cost_usd' => round($result->costUsd(), 6),
                'latency_ms' => $result->latencyMs,
            ],
        ];
    }
}
