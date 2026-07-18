<?php

namespace App\Services;

use App\Exceptions\GeminiException;
use App\Exceptions\GeminiRateLimitException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * A thin client over the Gemini REST API (no SDK — Http client, so every call is
 * fakeable). Always requests structured JSON via `response_schema` so the output
 * parses deterministically, and surfaces token usage so callers can meter it.
 *
 * @phpstan-type GeminiResult array{data: array<string, mixed>, tokens_in: int, tokens_out: int, model: string}
 */
class GeminiService
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta/models';

    /**
     * Ask Gemini for JSON matching $schema. Returns the parsed data plus usage.
     *
     * @param  array<string, mixed>  $schema
     * @return array{data: array<string, mixed>, tokens_in: int, tokens_out: int, model: string}
     */
    public function generateJson(string $prompt, array $schema, ?string $model = null): array
    {
        $model ??= (string) config('services.gemini.model', 'gemini-flash-latest');

        $response = Http::asJson()->post(
            self::BASE."/{$model}:generateContent?key=".config('services.gemini.key'),
            [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => [
                    'response_mime_type' => 'application/json',
                    'response_schema' => $schema,
                ],
            ],
        );

        if ($response->status() === 429) {
            Log::warning('Gemini rate limited (429).', ['model' => $model]);

            throw new GeminiRateLimitException('Gemini rate limit hit.');
        }

        if ($response->failed()) {
            // Log Google's actual reason (e.g. API_KEY_INVALID) — the exception
            // message shown to the user stays generic.
            $reason = data_get($response->json(), 'error.message', $response->body());

            Log::error('Gemini request failed.', [
                'status' => $response->status(),
                'model' => $model,
                'reason' => is_string($reason) ? mb_substr($reason, 0, 500) : $reason,
            ]);

            throw new GeminiException('Gemini request failed: '.$response->status());
        }

        $json = $response->json();
        $text = data_get($json, 'candidates.0.content.parts.0.text');
        $data = is_string($text) ? json_decode($text, true) : null;

        if (! is_array($data)) {
            throw new GeminiException('Gemini returned unparseable output.');
        }

        return [
            'data' => $data,
            'tokens_in' => (int) data_get($json, 'usageMetadata.promptTokenCount', 0),
            'tokens_out' => (int) data_get($json, 'usageMetadata.candidatesTokenCount', 0),
            'model' => $model,
        ];
    }
}
