<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SaveArticleTest extends TestCase
{
    use RefreshDatabase;

    private function article(string $title = 'A story'): NewsArticle
    {
        $article = new NewsArticle;
        $article->title = $title;
        $article->save();

        return $article->fresh();
    }

    public function test_guests_cannot_save(): void
    {
        $article = $this->article();

        $this->postJson("/articles/{$article->id}/save")->assertUnauthorized();
        $this->assertSame(0, $article->fresh()->saves);
    }

    public function test_user_can_save_and_unsave(): void
    {
        $user = User::factory()->create();
        $article = $this->article();

        $this->actingAs($user)->postJson("/articles/{$article->id}/save")
            ->assertOk()
            ->assertExactJson(['id' => $article->id, 'saved' => true, 'saves' => 1]);
        $this->assertTrue($user->savedArticles()->whereKey($article->id)->exists());

        $this->actingAs($user)->deleteJson("/articles/{$article->id}/save")
            ->assertOk()
            ->assertExactJson(['id' => $article->id, 'saved' => false, 'saves' => 0]);
        $this->assertFalse($user->savedArticles()->whereKey($article->id)->exists());
    }

    public function test_saving_twice_counts_once_and_unsaving_never_goes_negative(): void
    {
        $user = User::factory()->create();
        $article = $this->article();

        $this->actingAs($user)->postJson("/articles/{$article->id}/save");
        $this->actingAs($user)->postJson("/articles/{$article->id}/save")->assertJsonPath('saves', 1);

        $this->actingAs($user)->deleteJson("/articles/{$article->id}/save");
        $this->actingAs($user)->deleteJson("/articles/{$article->id}/save")->assertJsonPath('saves', 0);
    }

    public function test_saves_count_across_users(): void
    {
        $article = $this->article();

        foreach (User::factory()->count(2)->create() as $user) {
            $this->actingAs($user)->postJson("/articles/{$article->id}/save");
        }

        $this->assertSame(2, $article->fresh()->saves);
    }

    public function test_unknown_article_is_not_found(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/articles/999999/save')->assertNotFound();
    }

    public function test_dashboard_lists_saved_articles_newest_saved_first(): void
    {
        $user = User::factory()->create();
        $first = $this->article('Saved first');
        $second = $this->article('Saved second');
        $this->article('Not saved');

        $this->actingAs($user)->postJson("/articles/{$first->id}/save");
        $this->actingAs($user)->postJson("/articles/{$second->id}/save");

        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('savedArticles', 2)
            ->where('savedArticles.0.title', 'Saved second')
            ->where('savedArticles.1.title', 'Saved first')
        );
    }

    public function test_saved_ids_are_shared_with_pages(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $this->actingAs($user)->postJson("/articles/{$article->id}/save");

        $this->actingAs($user)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('savedIds', [$article->id])
        );
    }

    public function test_guests_get_no_saved_ids(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('savedIds', []));
    }
}
