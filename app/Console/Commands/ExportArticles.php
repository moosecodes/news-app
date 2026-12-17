<?php

namespace App\Console\Commands;

use App\Models\NewsArticle;
use Illuminate\Console\Command;

/**
 * Prints articles as JSON lines for the ML scripts (ml/scripts/pull-data.sh).
 * No user data: only article fields and their labels.
 */
class ExportArticles extends Command
{
    protected $signature = 'ml:export {--labeled : Only articles whose source labeled the category}';

    protected $description = 'Export articles as JSON lines for training and evaluation';

    public function handle(): int
    {
        NewsArticle::query()
            ->when($this->option('labeled'), fn ($q) => $q->where('category_source', 'source'))
            ->orderBy('id')
            ->select(['id', 'api_source', 'source_id', 'title', 'description', 'category', 'category_source', 'publishedAt', 'link'])
            ->lazyById(500)
            ->each(fn (NewsArticle $article) => $this->line(json_encode($article->only([
                'id', 'api_source', 'source_id', 'title', 'description', 'category', 'category_source', 'publishedAt', 'link',
            ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));

        return self::SUCCESS;
    }
}
