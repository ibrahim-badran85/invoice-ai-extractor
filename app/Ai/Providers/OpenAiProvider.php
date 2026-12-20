<?php

namespace App\Ai\Providers;

use App\Ai\Contracts\LlmProvider;
use App\Ai\Exceptions\ProviderUnavailable;
use App\Ai\LlmRequest;
use App\Ai\LlmResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Chat Completions with structured outputs: the schema is sent as
 * response_format, so the model is constrained to the shape we validate.
 */
final readonly class OpenAiProvider implements LlmProvider
{
    public function __construct(
        private string $apiKey,
        private string $baseUrl,
        private string $modelName,
        private int $timeoutSeconds,
    ) {}

    public function name(): string
    {
        return 'openai';
    }

    public function model(): string
    {
        return $this->modelName;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        if ($this->apiKey === '') {
            throw new ProviderUnavailable('OPENAI_API_KEY is not set');
        }

        $startedAt = microtime(true);

        try {
            $response = Http::withToken($this->apiKey)
                ->timeout($this->timeoutSeconds)
                ->retry(
                    times: 2,
                    sleepMilliseconds: 250,
                    when: fn (Throwable $error) => $error instanceof ConnectionException
                        || ($error instanceof RequestException && $error->response->serverError()),
                )
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                    'model' => $this->modelName,
                    'messages' => [
                        ['role' => 'system', 'content' => $request->systemPrompt],
                        ['role' => 'user', 'content' => $request->userPrompt],
                    ],
                    'temperature' => 0,
                    'max_tokens' => $request->maxOutputTokens,
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => [
                            'name' => 'invoice',
                            'strict' => true,
                            'schema' => $request->jsonSchema,
                        ],
                    ],
                ]);
        } catch (Throwable $error) {
            throw new ProviderUnavailable('OpenAI request failed: '.$error->getMessage(), previous: $error);
        }

        if ($response->failed()) {
            throw new ProviderUnavailable('OpenAI returned HTTP '.$response->status());
        }

        $content = $response->json('choices.0.message.content');

        if (! is_string($content)) {
            throw new ProviderUnavailable('OpenAI response had no message content');
        }

        return new LlmResponse(
            content: $content,
            promptTokens: (int) $response->json('usage.prompt_tokens', 0),
            completionTokens: (int) $response->json('usage.completion_tokens', 0),
            latencyMs: (int) round((microtime(true) - $startedAt) * 1000),
            model: (string) $response->json('model', $this->modelName),
        );
    }
}
