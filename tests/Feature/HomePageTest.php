<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    private function article(string $source, string $title, ?string $publishedAt): void
    {
        $article = new NewsArticle;
        $article->api_source = $source;
        $article->title = $title;
        $article->publishedAt = $publishedAt;
        $article->save();
    }

    public function test_newest_includes_both_sources_ordered_by_publish_time(): void
    {
        $this->article('newsapi.org', 'Older newsapi story', '2026-12-15T09:00:00Z');
        $this->article('newsdata.io', 'Newest newsdata story', '2026-12-16T15:00:00Z');
        $this->article('newsapi.org', 'Middle newsapi story', '2026-12-16T08:00:00Z');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('HomePage')
            ->has('newest', 3)
            ->where('newest.0.title', 'Newest newsdata story')
            ->where('newest.1.title', 'Middle newsapi story')
            ->where('newest.2.title', 'Older newsapi story')
        );
    }

    public function test_newest_is_limited_to_ten(): void
    {
        foreach (range(1, 12) as $i) {
            $this->article('newsapi.org', "Story {$i}", sprintf('2026-12-16T%02d:00:00Z', $i));
        }

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('newest', 10)
            ->where('newest.0.title', 'Story 12')
        );
    }
}
