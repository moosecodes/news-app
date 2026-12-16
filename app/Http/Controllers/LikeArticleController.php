<?php

namespace App\Http\Controllers;

use App\Models\NewsArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LikeArticleController extends Controller
{
    public function like(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'article_id' => ['required', 'integer'],
        ]);

        $article = NewsArticle::findOrFail($validated['article_id']);
        $article->increment('favs');

        return response()->json($article->fresh());
    }
}
