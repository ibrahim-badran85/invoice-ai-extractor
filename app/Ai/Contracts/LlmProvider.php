<?php

namespace App\Ai\Contracts;

use App\Ai\Exceptions\ProviderUnavailable;
use App\Ai\LlmRequest;
use App\Ai\LlmResponse;

interface LlmProvider
{
    public function name(): string;

    public function model(): string;

    /**
     * Send one completion request.
     *
     * @throws ProviderUnavailable
     */
    public function complete(LlmRequest $request): LlmResponse;
}
