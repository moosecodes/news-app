<?php

namespace App\Services;

use Anthropic\Client;
use RuntimeException;

/**
 * NewsWriter backed by the Claude API (official Anthropic PHP SDK), with JSON
 * schema structured outputs so responses always parse.
 */
class ClaudeNewsWriter implements NewsWriter
{
    private const RULES = <<<'TXT'
        You write for Cipher News, a news aggregator. You receive headlines and short descriptions exactly as
        news outlets published them. Use only facts stated in that material: never add names, numbers, dates,
        causes or context from your own knowledge, and never speculate. If outlets disagree, say so briefly.
        Write in plain, neutral, present-tense English, without hype or opinion, and do not mention that you
        are an AI or refer to "the articles" or "the outlets' descriptions".
        TXT;

    private ?Client $client = null;

    public function enabled(): bool
    {
        return (bool) config('services.anthropic.key');
    }

    public function model(): string
    {
        return config('services.anthropic.model');
    }

    public function summarizeStory(array $coverage): string
    {
        $material = collect($coverage)
            ->map(fn ($a, $i) => sprintf("[%d] %s: %s\n%s", $i + 1, $a['source'], $a['title'], $a['description'] ?? ''))
            ->implode("\n\n");

        $result = $this->json(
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
    private function json(string $system, string $user, array $schema, int $maxTokens): array
    {
        $message = $this->client()->messages->create(
            model: $this->model(),
            maxTokens: $maxTokens,
            system: $system,
            messages: [['role' => 'user', 'content' => $user]],
            // Short, simple writing: little thinking needed.
            outputConfig: [
                'effort' => config('services.anthropic.effort'),
                'format' => ['type' => 'json_schema', 'schema' => $schema],
            ],
        );

        if ($message->stopReason !== 'end_turn') {
            throw new RuntimeException("Claude stopped with {$message->stopReason}");
        }
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                return json_decode($block->text, true, flags: JSON_THROW_ON_ERROR);
            }
        }

        throw new RuntimeException('Claude returned no text');
    }

    private function client(): Client
    {
        return $this->client ??= new Client(
            apiKey: config('services.anthropic.key'),
            requestOptions: ['maxRetries' => 2],
        );
    }
}
