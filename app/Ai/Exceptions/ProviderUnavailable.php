<?php

namespace App\Ai\Exceptions;

use RuntimeException;

/**
 * The provider could not answer: network failure, timeout, 5xx, rate limit that
 * outlived the retries, or a missing key. The extractor falls back to rules.
 */
class ProviderUnavailable extends RuntimeException {}
