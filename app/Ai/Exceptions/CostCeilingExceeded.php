<?php

namespace App\Ai\Exceptions;

use RuntimeException;

/**
 * The next call would cost more than the per-document budget allows. The
 * extractor stops before spending, and never silently continues.
 */
class CostCeilingExceeded extends RuntimeException {}
