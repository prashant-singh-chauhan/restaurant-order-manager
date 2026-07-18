<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A non-retryable failure talking to Gemini (bad request, auth, malformed output).
 */
class GeminiException extends RuntimeException {}
