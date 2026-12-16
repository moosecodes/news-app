<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleInteractionTest extends TestCase
{
    use RefreshDatabase;

    private function makeArticle(): NewsArticle
    {
        $article = new NewsArticle;
        $article->title = 'Test headline';
        $article->save();

        return $article->fresh();
    }

    public function test_like_increments_favs_and_returns_article(): void
    {
        $article = $this->makeArticle();

        $this->putJson('/api/like', ['article_id' => $article->id])
            ->assertOk()
            ->assertJson(['id' => $article->id, 'favs' => 1]);

        $this->putJson('/api/like', ['article_id' => $article->id])
            ->assertJson(['favs' => 2]);
    }

    public function test_viewed_increments_views_and_returns_article(): void
    {
        $article = $this->makeArticle();

        $this->postJson('/api/viewed', ['article_id' => $article->id])
            ->assertOk()
            ->assertJson(['id' => $article->id, 'views' => 1]);
    }

    public function test_unknown_article_returns_404(): void
    {
        $this->putJson('/api/like', ['article_id' => 999999])->assertNotFound();
        $this->postJson('/api/viewed', ['article_id' => 999999])->assertNotFound();
    }

    public function test_missing_article_id_is_rejected(): void
    {
        $this->putJson('/api/like', [])->assertUnprocessable();
        $this->postJson('/api/viewed', [])->assertUnprocessable();
    }

    public function test_article_actions_are_rate_limited_per_visitor(): void
    {
        $article = $this->makeArticle();

        for ($i = 0; $i < 20; $i++) {
            $this->putJson('/api/like', ['article_id' => $article->id])->assertOk();
        }

        $this->putJson('/api/like', ['article_id' => $article->id])->assertStatus(429);
        $this->assertSame(20, $article->fresh()->favs);
    }

    public function test_news_fetch_is_rate_limited_globally(): void
    {
        // Pretend both limited calls already happened this hour so no real API is hit.
        \Illuminate\Support\Facades\RateLimiter::hit(md5('news-fetchnews-fetch'), 3600);
        \Illuminate\Support\Facades\RateLimiter::hit(md5('news-fetchnews-fetch'), 3600);

        $this->getJson('/api/news/fetch')->assertStatus(429);
    }
}
