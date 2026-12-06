<?php

namespace App\Agent\Exceptions;

use RuntimeException;

/**
 * The model can't answer and retrying won't help (invalid key, bad request).
 * Rate limits and server errors are NOT this: they bubble up so the queue retries.
 */
final class LanguageModelUnavailable extends RuntimeException {}
