<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * NewsWriter backed by the OpenAI Chat Completions API, called with Laravel's
 * HTTP client. JSON-schema structured outputs (strict) make responses parse.
 */
class OpenAiNewsWriter implements NewsWriter
{
    private const RULES = <<<'TXT'
        You write for Cipher News, a news aggregator. You receive headlines and short descriptions exactly as
        news outlets published them. Use only facts stated in that material: never add names, numbers, dates,
        causes or context from your own knowledge, and never speculate. If outlets disagree, say so briefly.
        Write in plain, neutral, present-tense English, without hype or opinion, and do not mention that you
        are an AI or refer to "the articles" or "the outlets' descriptions".
        TXT;

    public function enabled(): bool
    {
        return (bool) config('services.openai.key');
    }

    public function model(): string
    {
        return config('services.openai.model');
    }

    public function summarizeStory(array $coverage): string
    {
        $material = collect($coverage)
            ->map(fn ($a, $i) => sprintf("[%d] %s: %s\n%s", $i + 1, $a['source'], $a['title'], $a['description'] ?? ''))
            ->implode("\n\n");

        $result = $this->json(
            'story_summary',
            self::RULES."\n\nSummarize one news story covered by several outlets in 2-3 sentences (at most 70 words): what happened, then any detail only some outlets report.",
            "Coverage of the story:\n\n{$material}",
            [
                'type' => 'object',
                'properties' => ['summary' => ['type' => 'string']],
                'required' => ['summary'],
                'additionalProperties' => false,
            ],
            maxTokens: 2000,
        );

        return trim($result['summary']);
    }

    public function briefing(array $stories, string $edition): array
    {
        $material = collect($stories)
            ->map(fn ($s) => sprintf("story_id %d (%d outlets): %s\n%s", $s['story_id'], $s['sources'], $s['title'], $s['description'] ?? ''))
            ->implode("\n\n");

        $result = $this->json(
            'briefing',
            self::RULES."\n\nWrite the {$edition} briefing: a short title (at most 8 words), then one item per story, "
                .'most important first, each a single sentence of at most 30 words. Use only the story_id values given; '
                .'skip stories that are trivia, quizzes, listicles or promotions. Between 4 and 7 items.',
            "Today's top stories:\n\n{$material}",
            [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string'],
                    'items' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'story_id' => ['type' => 'integer'],
                                'text' => ['type' => 'string'],
                            ],
                            'required' => ['story_id', 'text'],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                'required' => ['title', 'items'],
                'additionalProperties' => false,
            ],
            maxTokens: 4000,
        );

        return ['title' => trim($result['title']), 'items' => $result['items']];
    }

    /** Sends one request and returns the decoded JSON answer. */
    private function json(string $name, string $system, string $user, array $schema, int $maxTokens): array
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
