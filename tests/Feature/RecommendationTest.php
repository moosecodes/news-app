<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use App\Models\User;
use App\Services\Recommender;
use App\Support\Vector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RecommendationTest extends TestCase
{
    use RefreshDatabase;

    private function article(string $title, ?array $vector, array $attributes = []): NewsArticle
    {
        $article = new NewsArticle;
        $article->title = $title;
        $article->api_source = 'rss';
        $article->source_id = 'Outlet';
        $article->publishedAt = now()->subHour()->utc()->toIso8601ZuluString();
        if ($vector !== null) {
            $norm = sqrt(array_sum(array_map(fn ($x) => $x * $x, $vector)));
            $article->embedding = Vector::pack(array_map(fn ($x) => $x / $norm, $vector));
            $article->embedding_model = 'test';
        }
        foreach ($attributes as $key => $value) {
            $article->{$key} = $value;
        }
        $article->save();
        $article->story_id ??= $article->id;
        $article->save();

        return $article;
    }

    public function test_recommends_recent_unsaved_articles_similar_to_saves(): void
    {
        $user = User::factory()->create();
        $saved = $this->article('Fed raises rates', [1, 0, 0]);
        $user->savedArticles()->attach($saved);

        $similar = $this->article('Markets react to rate rise', [0.9, 0.2, 0]);
        $this->article('Cup final tonight', [0, 1, 0]);
        $this->article('Same story as the save', [1, 0.05, 0], ['story_id' => $saved->id]);
        $old = $this->article('Rates explainer', [1, 0.1, 0]);
        $old->created_at = now()->subDays(5);
        $old->save();
        $this->article('Not embedded yet', null);

        $ids = app(Recommender::class)->forUser($user)->pluck('id')->all();

        $this->assertSame([$similar->id], $ids);
    }

    public function test_at_most_two_recommendations_per_topic(): void
    {
        $user = User::factory()->create();
        $user->savedArticles()->attach($this->article('Saved', [1, 0, 0]));
        foreach ([0.1, 0.2, 0.3] as $i => $y) {
            $this->article("Business {$i}", [1, $y, 0], ['category' => 'business']);
        }
        $other = $this->article('Tech', [1, 0.4, 0], ['category' => 'technology']);

        $picked = app(Recommender::class)->forUser($user);

        $this->assertCount(3, $picked);
        $this->assertSame(2, $picked->where('category', 'business')->count());
        $this->assertContains($other->id, $picked->pluck('id'));
    }

    public function test_users_without_saves_and_guests_get_no_recommendations(): void
    {
        $this->article('Anything', [1, 0, 0]);
        $user = User::factory()->create();

        $this->assertCount(0, app(Recommender::class)->forUser($user));
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('forYou', []));
    }

    public function test_homepage_shows_recommendations_to_signed_in_users(): void
    {
        $user = User::factory()->create();
        $user->savedArticles()->attach($this->article('Saved', [1, 0, 0]));
        $similar = $this->article('Similar', [0.9, 0.3, 0]);

        $this->actingAs($user)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            // Already in "Latest", so not repeated.
            ->where('forYou', []));

        // Push it out of the newest ten; now it is only a recommendation.
        for ($i = 0; $i < 12; $i++) {
            $this->article("Newer {$i}", null, ['publishedAt' => now()->addMinutes($i)->utc()->toIso8601ZuluString()]);
        }
        $this->actingAs($user)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('forYou.0.id', $similar->id));
    }

    public function test_trending_weighs_engagement_by_age(): void
    {
        $fresh = $this->article('Fresh and liked', null, ['favs' => 3]);
        $stale = $this->article('Old but popular', null, [
            'favs' => 10,
            'publishedAt' => now()->subHours(48)->utc()->toIso8601ZuluString(),
        ]);
        $saved = $this->article('Saved once', null, ['saves' => 1]);
        $this->article('Quiet', null);

        $this->assertSame([$fresh->id, $saved->id, $stale->id], NewsArticle::trending(3)->pluck('id')->all());
    }

    public function test_trending_falls_back_to_most_liked(): void
    {
        $liked = $this->article('Liked long ago', null, ['favs' => 5]);
        $liked->created_at = now()->subDays(10);
        $liked->save();
        $recent = $this->article('Viewed once', null, ['views' => 1]);

        $this->assertSame([$recent->id, $liked->id], NewsArticle::trending(2)->pluck('id')->all());
    }
}
