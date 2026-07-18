<?php

namespace App\Exceptions;

/**
 * Gemini returned 429. Retryable — the calling job lets the queue back off and
 * try again rather than failing the enrichment.
 */
class GeminiRateLimitException extends GeminiException {}
