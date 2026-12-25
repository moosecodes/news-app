<?php

namespace App\Services;

/** NewsWriter backed by the OpenAI Chat Completions API (see OpenAiClient). */
class OpenAiNewsWriter implements NewsWriter
{
    private const RULES = <<<'TXT'
        You write for Cipher News, a news aggregator. You receive headlines and short descriptions exactly as
        news outlets published them. Use only facts stated in that material: never add names, numbers, dates,
        causes or context from your own knowledge, and never speculate. If outlets disagree, say so briefly.
        Write in plain, neutral, present-tense English, without hype or opinion, and do not mention that you
        are an AI or refer to "the articles" or "the outlets' descriptions".
        TXT;

    public function __construct(private OpenAiClient $openAi)
    {
    }

    public function enabled(): bool
    {
        return $this->openAi->enabled();
    }

    public function model(): string
    {
        return $this->openAi->model();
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

    private function json(string $name, string $system, string $user, array $schema, int $maxTokens): array
    {
        return $this->openAi->json($name, $system, $user, $schema, $maxTokens);
    }
}
