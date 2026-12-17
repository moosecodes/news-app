<?php

namespace App\Http\Controllers;

use App\Models\NewsArticle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SearchNewsController extends Controller
{
    private const MAX_RESULTS = 40;

    /**
     * Search stored articles. Every word must appear in the headline,
     * description or source name; newest matches first.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'searchQuery' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $words = Str::of($validated['searchQuery'])
            ->squish()
            ->explode(' ')
            ->filter(fn ($word) => mb_strlen($word) >= 2)
            ->take(8);

        if ($words->isEmpty()) {
            return response()->json(['results' => []]);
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

        return response()->json([
            'results' => $query
                ->orderByDesc('publishedAt')
                ->orderByDesc('id')
                ->limit(self::MAX_RESULTS)
                ->get(),
        ]);
    }
}
