<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The OpenAI Chat Completions API, called with Laravel's HTTP client.
 * JSON-schema structured outputs (strict) make every answer parse.
 */
class OpenAiClient
{
    public function enabled(): bool
    {
        return (bool) config('services.openai.key');
    }

    public function model(): string
    {
        return config('services.openai.model');
    }

    /** Sends one request and returns the decoded JSON answer. */
    public function json(string $name, string $system, string $user, array $schema, int $maxTokens): array
    {
        $body = [
            'model' => $this->model(),
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
            // Includes any reasoning tokens on reasoning models.
            'max_completion_tokens' => $maxTokens,
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => $name, 'strict' => true, 'schema' => $schema],
            ],
        ];
        // Only reasoning models accept this, so it is sent only when configured.
        if ($effort = config('services.openai.reasoning_effort')) {
            $body['reasoning_effort'] = $effort;
        }

        $choice = $this->http()->post('chat/completions', $body)->throw()->json('choices.0');

        if (! empty($choice['message']['refusal'])) {
            throw new RuntimeException('OpenAI refused: '.$choice['message']['refusal']);
        }
        if (($choice['finish_reason'] ?? null) !== 'stop') {
            throw new RuntimeException('OpenAI stopped with '.($choice['finish_reason'] ?? 'no choice'));
        }

        return json_decode($choice['message']['content'], true, flags: JSON_THROW_ON_ERROR);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.openai.url'))
            ->withToken(config('services.openai.key'))
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(120)
            // Retry rate limits, overload and network errors, not bad requests.
            ->retry(3, 2000, fn ($e) => ! $e instanceof RequestException
                || in_array($e->response->status(), [429, 500, 502, 503], true), throw: true);
    }
}
