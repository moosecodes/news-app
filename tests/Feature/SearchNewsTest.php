<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use App\Models\SearchQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchNewsTest extends TestCase
{
    use RefreshDatabase;

    private function article(string $title, array $attributes = []): NewsArticle
    {
        $article = new NewsArticle;
        $article->title = $title;
        foreach ($attributes as $key => $value) {
            $article->{$key} = $value;
        }
        $article->save();

        return $article;
    }

    private function search(string $query)
    {
        return $this->postJson('/api/search', ['searchQuery' => $query]);
    }

    public function test_matches_title_description_and_source_case_insensitively(): void
    {
        $this->article('Nvidia stock slides', ['publishedAt' => '2026-12-16T01:00:00Z']);
        $this->article('Chip makers rally', ['description' => 'NVIDIA leads gains', 'publishedAt' => '2026-12-16T02:00:00Z']);
        $this->article('Weather update', ['source_id' => 'Nvidia Blog', 'publishedAt' => '2026-12-16T03:00:00Z']);
        $this->article('Unrelated story');

        $this->search('nvidia')
            ->assertOk()
            ->assertJsonCount(3, 'results')
            ->assertJsonPath('results.0.title', 'Weather update')
            ->assertJsonPath('results.2.title', 'Nvidia stock slides');
    }

    public function test_every_word_must_match(): void
    {
        $this->article('Packers beat the Bears');
        $this->article('Bears lose again');

        $this->search('  bears   packers ')
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.title', 'Packers beat the Bears');
    }

    public function test_like_wildcards_in_the_query_are_literal(): void
    {
        $this->article('Rates rise 5% today');
        $this->article('Rates rise 50 points');

        $this->search('5%')
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.title', 'Rates rise 5% today');
    }

    public function test_no_matches_returns_an_empty_list(): void
    {
        $this->article('Something else');

        $this->search('zebra')->assertOk()->assertJsonPath('results', []);
    }

    public function test_query_is_validated(): void
    {
        $this->postJson('/api/search', [])->assertUnprocessable();
        $this->search('a')->assertUnprocessable();
        $this->search(str_repeat('a', 101))->assertUnprocessable();
    }

    public function test_results_are_capped(): void
    {
        foreach (range(1, 45) as $i) {
            $this->article("Election update {$i}");
        }

        $this->search('election')->assertOk()->assertJsonCount(40, 'results');
    }

    public function test_searches_are_logged_anonymously(): void
    {
        $match = $this->article('Nvidia stock slides');

        $response = $this->search('  nvidia   stock ')->assertOk();

        $search = SearchQuery::sole();
        $response->assertJsonPath('search_id', $search->id);
        $this->assertSame('nvidia stock', $search->query);
        $this->assertSame('keyword', $search->mode);
        $this->assertSame([$match->id], $search->result_ids);
    }

    public function test_opening_a_result_is_recorded(): void
    {
        $match = $this->article('Nvidia stock slides');
        $other = $this->article('Unrelated story');
        $searchId = $this->search('nvidia')->json('search_id');

        $this->postJson("/api/search/{$searchId}/click", ['article_id' => $match->id, 'position' => 0])
            ->assertOk();
        $this->postJson("/api/search/{$searchId}/click", ['article_id' => $other->id, 'position' => 1])
            ->assertStatus(422);
        $this->postJson('/api/search/999/click', ['article_id' => $match->id, 'position' => 0])
            ->assertNotFound();

        $this->assertDatabaseCount('search_clicks', 1);
        $this->assertDatabaseHas('search_clicks', ['news_article_id' => $match->id, 'position' => 0]);
    }
}
