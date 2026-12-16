<?php

namespace App\Http\Controllers;

use App\Models\NewsArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ViewedArticleController extends Controller
{
    public function viewed(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'article_id' => ['required', 'integer'],
        ]);

        $article = NewsArticle::findOrFail($validated['article_id']);
        $article->increment('views');

        return response()->json($article->fresh());
    }
}
