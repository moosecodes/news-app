<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Briefing extends Model
{
    protected $fillable = ['edition', 'title', 'items', 'model'];

    protected $casts = ['items' => 'array'];

    /** The newest briefing from the last day, with the article each item links to. */
    public static function forHomepage(): ?array
    {
        $briefing = static::where('created_at', '>=', now()->subDay())->latest()->first();
        if (! $briefing) {
            return null;
        }
        $articles = NewsArticle::whereIn('id', collect($briefing->items)->pluck('article_id'))
            ->get(['id', 'title', 'link', 'source_id'])
            ->keyBy('id');

        return [
            'title' => $briefing->title,
            'edition' => $briefing->edition,
            'created_at' => $briefing->created_at,
            'items' => collect($briefing->items)
                ->filter(fn ($item) => $articles->has($item['article_id']))
                ->map(fn ($item) => [...$item, 'article' => $articles[$item['article_id']]])
                ->values(),
        ];
    }
}
