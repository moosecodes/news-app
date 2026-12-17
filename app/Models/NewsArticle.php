<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NewsArticle extends Model
{
    use HasFactory;

    protected $fillable = [
        'favs',
        'views',
        'saves',
    ];

    /**
     * Newest stories for the homepage, alternating between sources so one
     * source can't fill the page. Each source's stories are newest first (by
     * publish time, ISO 8601 strings), the source with the newest story leads,
     * and when a source runs out the others fill the remaining slots.
     */
    public static function homepageMix(int $limit = 10): Collection
    {
        $bySource = static::query()
            ->whereNotNull('api_source')
            ->distinct()
            ->pluck('api_source')
            ->map(fn (string $source) => static::query()
                ->where('api_source', $source)
                ->orderByDesc('publishedAt')
                ->orderByDesc('id')
                ->limit($limit)
                ->get())
            ->sortByDesc(fn (Collection $articles) => $articles->first()?->publishedAt)
            ->values();

        $mixed = new Collection;
        for ($i = 0; $mixed->count() < $limit && $bySource->contains(fn ($a) => $a->has($i)); $i++) {
            foreach ($bySource as $articles) {
                if ($articles->has($i) && $mixed->count() < $limit) {
                    $mixed->push($articles[$i]);
                }
            }
        }

        return $mixed;
    }
}
