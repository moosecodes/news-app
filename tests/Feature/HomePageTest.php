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

    public function test_sources_alternate_even_when_one_is_much_newer(): void
    {
        foreach (range(1, 4) as $i) {
            $this->article('newsdata.io', "Data {$i}", sprintf('2026-12-16T1%d:00:00Z', $i));
            $this->article('newsapi.org', "Api {$i}", sprintf('2026-12-15T0%d:00:00Z', $i));
        }

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('newest', 8)
            ->where('newest.0.title', 'Data 4')
            ->where('newest.1.title', 'Api 4')
            ->where('newest.2.title', 'Data 3')
            ->where('newest.3.title', 'Api 3')
            ->where('newest.7.title', 'Api 1')
        );
    }

    public function test_other_source_fills_in_when_one_runs_out(): void
    {
        foreach (range(1, 8) as $i) {
            $this->article('newsdata.io', "Data {$i}", sprintf('2026-12-16T%02d:00:00Z', $i));
        }
        $this->article('newsapi.org', 'Only api story', '2026-12-15T00:00:00Z');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('newest', 9)
            ->where('newest.0.title', 'Data 8')
            ->where('newest.1.title', 'Only api story')
            ->where('newest.2.title', 'Data 7')
            ->where('newest.8.title', 'Data 1')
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
