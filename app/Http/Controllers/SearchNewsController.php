<?php

namespace App\Http\Controllers;

use App\Models\NewsArticle;
use App\Models\SearchQuery;
use App\Services\MlClient;
use App\Services\SemanticSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SearchNewsController extends Controller
{
    private const MAX_RESULTS = 40;

    /**
     * Search stored articles by meaning (SemanticSearch), most relevant
     * first. If the ML service is unavailable, fall back to keywords: every
     * word must appear in the headline, description or source; newest first.
     */
    public function search(Request $request, MlClient $ml, SemanticSearch $semantic): JsonResponse
    {
        $validated = $request->validate([
            'searchQuery' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        if ($ml->enabled()) {
            try {
                $results = $semantic->search($validated['searchQuery'], self::MAX_RESULTS);

                return $this->respond($validated['searchQuery'], 'semantic', $results);
            } catch (Throwable $e) {
                Log::warning('Semantic search unavailable, using keywords', ['error' => $e->getMessage()]);
            }
        }

        $words = Str::of($validated['searchQuery'])
            ->squish()
            ->explode(' ')
            ->filter(fn ($word) => mb_strlen($word) >= 2)
            ->take(8);

        if ($words->isEmpty()) {
            return $this->respond($validated['searchQuery'], 'keyword', collect());
        }

        $query = NewsArticle::query();
        foreach ($words as $word) {
            // Escape LIKE wildcards; ESCAPE is explicit so MySQL and SQLite agree.
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';
            $query->where(fn (Builder $q) => $q
                ->whereRaw("title LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("description LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("source_id LIKE ? ESCAPE '!'", [$like]));
        }

        $results = $query
            ->orderByDesc('publishedAt')
            ->orderByDesc('id')
            ->limit(self::MAX_RESULTS)
            ->get();

        return $this->respond($validated['searchQuery'], 'keyword', $results);
    }

    /**
     * Records a result being opened, for evaluating search quality. Only
     * articles that were in that search's results are accepted.
     */
    public function click(Request $request, SearchQuery $search): JsonResponse
    {
        $validated = $request->validate([
            'article_id' => ['required', 'integer'],
            'position' => ['required', 'integer', 'min:0', 'max:'.(self::MAX_RESULTS - 1)],
        ]);

        abort_unless(in_array($validated['article_id'], $search->result_ids, true), 422, 'Not a result of this search.');

        $search->clicks()->create([
            'news_article_id' => $validated['article_id'],
            'position' => $validated['position'],
        ]);

        return response()->json(['recorded' => true]);
    }

    /** Logs the search anonymously (no user, no IP) and returns the results. */
    private function respond(string $query, string $mode, $results): JsonResponse
    {
        $search = SearchQuery::create([
            'query' => Str::squish($query),
            'mode' => $mode,
            'result_ids' => $results->pluck('id')->all(),
        ]);

        return response()->json([
            'search_id' => $search->id,
            'mode' => $mode,
            'results' => $results,
        ]);
    }
}
