<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use App\Models\StorySummary;
use App\Support\Vector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The Laravel side of the ML pipeline, with the Python service faked: each
 * text is mapped to a hand-picked 3-dimensional vector.
 */
class MlPipelineTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, float[]> text prefix => vector */
    private array $vectors = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ml.url' => 'http://ml.test']);
    }

    private function unit(float ...$v): array
    {
        $norm = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v)));

        return array_map(fn ($x) => $x / $norm, $v);
    }

    /** Without $classify, /classify answers 503 like a service with no trained model. */
    private function fakeMl(array $classify = null, int $classifyStatus = 200): void
    {
        if ($classify === null) {
            $classifyStatus = 503;
        }
        Http::fake([
            'ml.test/embed' => function (Request $request) {
                $vectors = array_map(function (string $text) {
                    foreach ($this->vectors as $prefix => $vector) {
                        if (str_starts_with($text, $prefix)) {
                            return $vector;
                        }
                    }

                    return $this->unit(0, 0, 1);
                }, $request['texts']);

                return Http::response(['model' => 'test-embedder', 'dim' => 3, 'vectors' => $vectors]);
            },
            'ml.test/classify' => $classifyStatus === 200
                ? fn (Request $request) => Http::response([
                    'model' => 'topics-v1',
                    'predictions' => array_slice($classify ?? [], 0, count($request['vectors'])),
                ])
                : Http::response(['detail' => 'No topic model'], $classifyStatus),
        ]);
    }

    private function article(string $title, array $attributes = []): NewsArticle
    {
        $article = new NewsArticle;
        $article->title = $title;
        $article->api_source = 'rss';
        $article->publishedAt = '2026-12-17T10:00:00Z';
        foreach ($attributes as $key => $value) {
            $article->{$key} = $value;
        }
        $article->save();

        return $article;
    }

    public function test_vectors_round_trip_through_binary(): void
    {
        $vector = [0.25, -0.5, 0.125];

        $this->assertSame($vector, Vector::unpack(Vector::pack($vector)));
        $this->assertSame(12, strlen(Vector::pack($vector)));
        $this->assertEqualsWithDelta(0.25 * 0.25 + 0.25, Vector::dot($vector, [0.25, -0.5, 0]), 1e-9);
    }

    public function test_embedding_text_drops_the_source_suffix(): void
    {
        $article = new NewsArticle;
        $article->title = 'Fed raises rates - CNN';
        $article->description = 'Inflation is sticky.';

        $this->assertSame('Fed raises rates. Inflation is sticky.', $article->embeddingText());
    }

    public function test_enrich_embeds_and_groups_similar_articles_into_stories(): void
    {
        $this->vectors = [
            'Fed raises rates' => $this->unit(1, 0, 0),
            'Central bank hikes' => $this->unit(0.95, 0.05, 0),
            'Cup final tonight' => $this->unit(0, 1, 0),
            'Fed raises again' => $this->unit(1, 0.01, 0),
        ];
        $this->fakeMl();
        $first = $this->article('Fed raises rates');
        $second = $this->article('Central bank hikes', ['source_id' => 'NPR']);
        $other = $this->article('Cup final tonight');
        // Same topic but a week later: a new story.
        $later = $this->article('Fed raises again', ['publishedAt' => '2026-12-24T10:00:00Z']);

        $this->artisan('news:enrich')
            ->expectsOutput('Embedded: 4')
            ->expectsOutput('Joined an existing story: 1')
            ->assertSuccessful();

        $this->assertSame($first->id, $first->fresh()->story_id);
        $this->assertSame($first->id, $second->fresh()->story_id);
        $this->assertSame($other->id, $other->fresh()->story_id);
        $this->assertSame($later->id, $later->fresh()->story_id);
        $this->assertSame('test-embedder', $first->fresh()->embedding_model);
        $this->assertCount(3, Vector::unpack($first->fresh()->embedding));

        // A second run has nothing left to do.
        $this->artisan('news:enrich')->expectsOutput('Embedded: 0')->assertSuccessful();
    }

    public function test_regroup_rebuilds_stories_and_drops_only_changed_summaries(): void
    {
        $this->vectors = [
            'Joon signs' => $this->unit(1, 0, 0),
            'Baker signs' => $this->unit(0.78, 0.626, 0),   // 0.78 to Joon: a different event
            'Fed raises' => $this->unit(0, 0, 1),
            'Fed hikes' => $this->unit(0, 0.02, 1),          // ~1.0 to Fed raises: same event
        ];
        $this->fakeMl();
        config(['services.ml.story_threshold' => 0.77]);
        $joon = $this->article('Joon signs');
        $baker = $this->article('Baker signs', ['source_id' => 'BBC']);
        $fed = $this->article('Fed raises');
        $fed2 = $this->article('Fed hikes', ['source_id' => 'NPR']);
        $this->artisan('news:enrich')->expectsOutput('Joined an existing story: 2')->assertSuccessful();
        $this->assertSame($joon->id, $baker->fresh()->story_id);

        foreach ([$joon->id, $fed->id] as $storyId) {
            StorySummary::create(['story_id' => $storyId, 'summary' => 'S', 'source_count' => 2, 'article_ids' => [], 'model' => 'm']);
        }

        config(['services.ml.story_threshold' => 0.80]);
        $this->artisan('news:enrich --regroup')
            ->expectsOutput('Regrouped: 2 stories changed, 1 AI summaries deleted (news:digest rewrites them)')
            ->expectsOutput('Joined an existing story: 0')
            ->assertSuccessful();

        $this->assertSame($joon->id, $joon->fresh()->story_id);
        $this->assertSame($baker->id, $baker->fresh()->story_id);
        $this->assertSame($fed->id, $fed2->fresh()->story_id);
        // The mixed story's summary is gone; the unchanged story keeps its own.
        $this->assertNull(StorySummary::find($joon->id));
        $this->assertNotNull(StorySummary::find($fed->id));
    }

    public function test_enrich_predicts_categories_only_for_unlabeled_articles(): void
    {
        $this->fakeMl(classify: [
            ['label' => 'sports', 'confidence' => 0.91],
            ['label' => 'world', 'confidence' => 0.31],
        ]);
        $confident = $this->article('Cup final tonight');
        $unsure = $this->article('Something vague');
        $labeled = $this->article('Labeled by feed', ['category' => 'health', 'category_source' => 'source']);

        $this->artisan('news:enrich')->expectsOutput('Categorized: 1')->assertSuccessful();

        $confident->refresh();
        $this->assertSame('sports', $confident->category);
        $this->assertSame('model', $confident->category_source);
        $this->assertEqualsWithDelta(0.91, $confident->category_confidence, 1e-6);
        $this->assertSame('topics-v1', $confident->category_model);

        $unsure->refresh();
        $this->assertNull($unsure->category);
        $this->assertSame('topics-v1', $unsure->category_model);

        $this->assertSame('health', $labeled->fresh()->category);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/classify') && count($r['vectors']) === 2);
    }

    public function test_reclassify_forgets_predictions_but_keeps_source_labels(): void
    {
        $this->fakeMl(classify: [['label' => 'business', 'confidence' => 0.8]]);
        $predicted = $this->article('Predicted', ['category' => 'sports', 'category_source' => 'model', 'category_model' => 'topics-v0', 'category_confidence' => 0.7]);
        $labeled = $this->article('Labeled', ['category' => 'health', 'category_source' => 'source']);

        $this->artisan('news:enrich --reclassify')->assertSuccessful();

        $this->assertSame('business', $predicted->fresh()->category);
        $this->assertSame('topics-v1', $predicted->fresh()->category_model);
        $this->assertSame('health', $labeled->fresh()->category);
    }

    public function test_enrich_without_a_trained_topic_model_still_succeeds(): void
    {
        $this->fakeMl(classifyStatus: 503);
        $article = $this->article('Anything');

        $this->artisan('news:enrich')->expectsOutput('Categorized: 0')->assertSuccessful();

        $this->assertNotNull($article->fresh()->embedding);
        $this->assertNull($article->fresh()->category_model);
    }

    public function test_enrich_fails_cleanly_when_the_service_is_down(): void
    {
        Http::fake(['ml.test/*' => Http::response('down', 502)]);
        $this->article('Anything');

        $this->artisan('news:enrich')->assertFailed();
    }

    public function test_enrich_is_skipped_when_ml_is_disabled(): void
    {
        config(['services.ml.url' => '']);

        $this->artisan('news:enrich')
            ->expectsOutput('ML service disabled (ML_URL is empty)')
            ->assertSuccessful();
    }

    private function embedAll(): void
    {
        $this->artisan('news:enrich')->assertSuccessful();
    }

    public function test_search_ranks_by_meaning(): void
    {
        $this->vectors = [
            'central bank rate hike' => $this->unit(1, 0, 0),
            'Fed raises rates' => $this->unit(1, 0.2, 0),
            'Rate rise expected' => $this->unit(1, 0.6, 0),
            'Cup final tonight' => $this->unit(0, 1, 0),
        ];
        $this->fakeMl();
        $best = $this->article('Fed raises rates');
        $second = $this->article('Rate rise expected');
        $this->article('Cup final tonight');
        $this->embedAll();

        $this->postJson('/api/search', ['searchQuery' => 'central bank rate hike'])
            ->assertOk()
            ->assertJsonPath('mode', 'semantic')
            ->assertJsonCount(2, 'results')
            ->assertJsonPath('results.0.id', $best->id)
            ->assertJsonPath('results.1.id', $second->id)
            ->assertJsonMissingPath('results.0.embedding');
    }

    public function test_search_keeps_exact_keyword_matches_even_when_dissimilar(): void
    {
        $this->vectors = ['Cup final' => $this->unit(0, 1, 0), 'cup' => $this->unit(1, 0, 0)];
        $this->fakeMl();
        $match = $this->article('Cup final tonight');
        $this->embedAll();

        $this->postJson('/api/search', ['searchQuery' => 'cup'])
            ->assertJsonPath('mode', 'semantic')
            ->assertJsonPath('results.0.id', $match->id);
    }

    public function test_search_falls_back_to_keywords_when_the_service_fails(): void
    {
        $match = $this->article('Nvidia stock slides');
        Http::fake(['ml.test/*' => Http::response('down', 500)]);

        $this->postJson('/api/search', ['searchQuery' => 'nvidia'])
            ->assertOk()
            ->assertJsonPath('mode', 'keyword')
            ->assertJsonPath('results.0.id', $match->id);
    }

    public function test_homepage_shows_one_article_per_story_with_its_source_count(): void
    {
        $lead = $this->article('Fed raises rates', ['source_id' => 'BBC News', 'publishedAt' => '2026-12-17T12:00:00Z']);
        $lead->story_id = $lead->id;
        $lead->save();
        $repeat = $this->article('Central bank hikes', ['source_id' => 'NPR', 'publishedAt' => '2026-12-17T11:00:00Z', 'story_id' => $lead->id]);
        $alone = $this->article('Cup final tonight', ['source_id' => 'BBC Sport', 'publishedAt' => '2026-12-17T10:00:00Z']);

        $newest = NewsArticle::homepageMix(10);

        $this->assertSame([$lead->id, $alone->id], $newest->pluck('id')->all());
        $this->assertSame(2, $newest[0]->story_sources);
        $this->assertSame(1, $newest[1]->story_sources);
        $this->assertNotContains($repeat->id, $newest->pluck('id'));
    }
}
