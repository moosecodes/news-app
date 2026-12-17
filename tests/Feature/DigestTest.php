<?php

namespace Tests\Feature;

use App\Models\Briefing;
use App\Models\NewsArticle;
use App\Models\StorySummary;
use App\Services\NewsWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DigestTest extends TestCase
{
    use RefreshDatabase;

    private FakeNewsWriter $writer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->writer = new FakeNewsWriter;
        $this->app->instance(NewsWriter::class, $this->writer);
        $this->travelTo(now()->setDate(2026, 12, 17)->setTime(9, 0));
    }

    private function article(string $title, string $source, int $storyId = null, array $attributes = []): NewsArticle
    {
        $article = new NewsArticle;
        $article->title = $title;
        $article->source_id = $source;
        $article->api_source = 'rss';
        $article->description = "About {$title}";
        $article->publishedAt = now()->subHours(2)->utc()->toIso8601ZuluString();
        foreach ($attributes as $key => $value) {
            $article->{$key} = $value;
        }
        $article->save();
        $article->story_id = $storyId ?? $article->id;
        $article->save();

        return $article;
    }

    /** A story covered by $outlets different outlets; returns its first article. */
    private function story(string $title, int $outlets): NewsArticle
    {
        $first = $this->article($title, 'Outlet 1');
        for ($i = 2; $i <= $outlets; $i++) {
            $this->article("{$title} ({$i})", "Outlet {$i}", $first->id);
        }

        return $first;
    }

    public function test_only_multi_outlet_stories_are_summarized(): void
    {
        $shared = $this->story('Fed raises rates', 3);
        $this->story('Local fair opens', 1);

        $this->artisan('news:digest')->expectsOutput('Story summaries written: 1')->assertSuccessful();

        $summary = StorySummary::sole();
        $this->assertSame($shared->id, $summary->story_id);
        $this->assertSame(3, $summary->source_count);
        $this->assertSame('fake-model', $summary->model);
        $this->assertCount(3, $this->writer->coverage[0]);
        $this->assertSame('Fed raises rates', $this->writer->coverage[0][0]['title']);
    }

    public function test_a_summary_is_rewritten_only_when_more_outlets_join(): void
    {
        $story = $this->story('Fed raises rates', 2);
        $this->artisan('news:digest')->assertSuccessful();
        $this->artisan('news:digest')->expectsOutput('Story summaries written: 0');

        $this->article('Fed raises rates (3)', 'Outlet 3', $story->id);
        $this->artisan('news:digest')->expectsOutput('Story summaries written: 1');

        $this->assertSame(3, StorySummary::sole()->source_count);
        $this->assertCount(2, $this->writer->coverage);
    }

    public function test_old_stories_and_the_daily_limit_are_respected(): void
    {
        config(['services.anthropic.daily_summaries' => 1]);
        $old = $this->article('Old news', 'Outlet 1', null, ['publishedAt' => now()->subDays(3)->utc()->toIso8601ZuluString()]);
        $this->article('Old news (2)', 'Outlet 2', $old->id, ['publishedAt' => now()->subDays(3)->utc()->toIso8601ZuluString()]);
        $this->story('First', 2);
        $this->story('Second', 2);

        $this->artisan('news:digest')->expectsOutput('Story summaries written: 1');
        $this->artisan('news:digest')->expectsOutput('Story summaries written: 0');
    }

    public function test_briefing_keeps_only_items_about_the_given_stories(): void
    {
        $a = $this->story('Fed raises rates', 3);
        $b = $this->story('Storm hits coast', 2);
        $c = $this->story('Cup final tonight', 1);
        $this->writer->briefingItems = [
            ['story_id' => $a->id, 'text' => 'Rates rise.'],
            ['story_id' => 999999, 'text' => 'Invented story.'],
            ['story_id' => $b->id, 'text' => 'A storm.'],
            ['story_id' => $a->id, 'text' => 'Duplicate.'],
            ['story_id' => $c->id, 'text' => 'The final.'],
        ];

        $this->artisan('news:digest --briefing')
            ->expectsOutput('Briefing 2026-12-17-morning: 3 items')
            ->assertSuccessful();

        $briefing = Briefing::sole();
        $this->assertSame([$a->id, $b->id, $c->id], array_column($briefing->items, 'story_id'));
        $this->assertSame($a->id, $briefing->items[0]['article_id']);
        $this->assertSame('2026-12-17-morning', $this->writer->edition);
        // Most-covered story is listed first for the writer.
        $this->assertSame($a->id, $this->writer->stories[0]['story_id']);
    }

    public function test_briefing_fails_without_enough_stories(): void
    {
        $this->story('Only one', 2);

        $this->artisan('news:digest --briefing')->assertFailed();
        $this->assertSame(0, Briefing::count());
    }

    public function test_nothing_happens_without_an_api_key(): void
    {
        $this->writer->enabled = false;
        $this->story('Fed raises rates', 3);

        $this->artisan('news:digest')
            ->expectsOutput('AI writing disabled (ANTHROPIC_API_KEY is not set)')
            ->assertSuccessful();
        $this->assertSame(0, StorySummary::count());
    }

    public function test_homepage_shows_the_briefing_and_story_summaries(): void
    {
        $a = $this->story('Fed raises rates', 2);
        $this->story('Storm hits coast', 2);
        $this->story('Cup final tonight', 2);
        $this->artisan('news:digest')->assertSuccessful();
        $this->artisan('news:digest --briefing')->assertSuccessful();

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('briefing.title', 'Fake briefing')
            ->has('briefing.items', 3)
            ->where('briefing.items.0.article.id', $a->id)
            ->where('newest.0.story_summary', fn ($summary) => str_starts_with($summary, 'Summary of')));
    }

    public function test_briefings_older_than_a_day_are_not_shown(): void
    {
        Briefing::create(['edition' => 'old', 'title' => 'Old', 'items' => [], 'model' => 'm']);
        $this->travel(25)->hours();

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('briefing', null));
    }
}

class FakeNewsWriter implements NewsWriter
{
    public bool $enabled = true;

    public array $coverage = [];

    public array $stories = [];

    public ?string $edition = null;

    public ?array $briefingItems = null;

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function model(): string
    {
        return 'fake-model';
    }

    public function summarizeStory(array $coverage): string
    {
        $this->coverage[] = $coverage;

        return 'Summary of '.count($coverage).' outlets.';
    }

    public function briefing(array $stories, string $edition): array
    {
        $this->stories = $stories;
        $this->edition = $edition;

        return [
            'title' => 'Fake briefing',
            'items' => $this->briefingItems ?? array_map(
                fn ($s) => ['story_id' => $s['story_id'], 'text' => "About {$s['title']}"],
                $stories,
            ),
        ];
    }
}
