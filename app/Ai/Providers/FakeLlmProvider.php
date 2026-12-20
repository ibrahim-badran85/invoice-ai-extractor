<?php

namespace App\Ai\Providers;

use App\Ai\Contracts\LlmProvider;
use App\Ai\Exceptions\ProviderUnavailable;
use App\Ai\LlmRequest;
use App\Ai\LlmResponse;
use Throwable;

/**
 * Test double: answers from a scripted queue. A test pushes what the model
 * should say (or the exception it should throw) and the extractor cannot tell
 * the difference, which is how the retry, repair and fallback paths are tested
 * without a network call.
 */
final class FakeLlmProvider implements LlmProvider
{
    /** @var array<int, LlmResponse|Throwable> */
    private array $script = [];

    /** @var array<int, LlmRequest> */
    private array $requests = [];

    public function __construct(private readonly string $modelName = 'fake-model') {}

    public function name(): string
    {
        return 'fake';
    }

    public function model(): string
    {
        return $this->modelName;
    }

    public function willRespondWith(string $content, int $promptTokens = 900, int $completionTokens = 200): self
    {
        $this->script[] = new LlmResponse($content, $promptTokens, $completionTokens, 5, $this->modelName);

        return $this;
    }

    public function willFailWith(Throwable $error): self
    {
        $this->script[] = $error;

        return $this;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $this->requests[] = $request;

        $next = array_shift($this->script);

        if ($next === null) {
            throw new ProviderUnavailable('FakeLlmProvider has no scripted response left');
        }

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }

    /**
     * @return array<int, LlmRequest>
     */
    public function requests(): array
    {
        return $this->requests;
    }
}
