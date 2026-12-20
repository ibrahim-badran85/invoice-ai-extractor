<?php

namespace App\Http\Controllers\Api;

use App\Extraction\ExtractInvoice;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExtractInvoiceRequest;
use App\Http\Resources\ExtractionResource;
use App\Models\ExtractionRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class ExtractionController extends Controller
{
    public function store(ExtractInvoiceRequest $request, ExtractInvoice $extractInvoice): JsonResponse
    {
        $file = $request->file('document');
        $disk = (string) config('ai.uploads.disk');
        $path = $file->store((string) config('ai.uploads.directory'), $disk);

        if ($path === false) {
            return response()->json([
                'error' => 'upload_failed',
                'message' => 'The document could not be stored.',
            ], 500);
        }

        $result = $extractInvoice->handle(
            absolutePath: Storage::disk($disk)->path($path),
            originalFilename: $file->getClientOriginalName(),
        );

        $run = $result->runId === null ? null : ExtractionRun::find($result->runId);

        if (! $result->succeeded()) {
            return response()->json([
                'error' => 'extraction_failed',
                'message' => 'No valid invoice data could be extracted from this document.',
                'run_id' => $run?->id,
                'errors' => $result->errors,
                'meta' => [
                    'provider' => $result->provider,
                    'model' => $result->model,
                    'attempts' => $result->attempts,
                    'cost_usd' => round($result->costUsd(), 6),
                ],
            ], 422);
        }

        return ExtractionResource::fromResult($result, $run)
            ->response()
            ->setStatusCode(JsonResponse::HTTP_OK);
    }

    public function show(ExtractionRun $run): JsonResource
    {
        return new JsonResource($run);
    }
}
