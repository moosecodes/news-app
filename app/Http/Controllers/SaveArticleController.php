<?php

namespace App\Http\Controllers;

use App\Models\NewsArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaveArticleController extends Controller
{
    /**
     * Add the article to the user's saved list. Saving twice is a no-op.
     */
    public function save(Request $request, NewsArticle $article): JsonResponse
    {
        DB::transaction(function () use ($request, $article) {
            $attached = $request->user()->savedArticles()->syncWithoutDetaching([$article->id])['attached'];
            if ($attached) {
                $article->increment('saves');
            }
        });

        return $this->state($article, true);
    }

    /**
     * Remove the article from the user's saved list.
     */
    public function unsave(Request $request, NewsArticle $article): JsonResponse
    {
        DB::transaction(function () use ($request, $article) {
            if ($request->user()->savedArticles()->detach($article->id) && $article->saves > 0) {
                $article->decrement('saves');
            }
        });

        return $this->state($article, false);
    }

    private function state(NewsArticle $article, bool $saved): JsonResponse
    {
        return response()->json([
            'id' => $article->id,
            'saved' => $saved,
            'saves' => $article->fresh()->saves,
        ]);
    }
}
