<?php

namespace App\Services;

/**
 * Writes AI text about the news. Implemented by OpenAiNewsWriter; tests bind
 * a fake. Inputs are only what the outlets published (headline, description),
 * and the prompts forbid adding facts that are not in them.
 */
interface NewsWriter
{
    public function enabled(): bool;

    public function model(): string;

    /**
     * @param  array<int, array{source: string, title: string, description: ?string}>  $coverage
     * @return string 2-3 sentences
     */
    public function summarizeStory(array $coverage): string;

    /**
     * @param  array<int, array{story_id: int, sources: int, title: string, description: ?string}>  $stories
     * @return array{title: string, items: array<int, array{story_id: int, text: string}>}
     */
    public function briefing(array $stories, string $edition): array;
}
