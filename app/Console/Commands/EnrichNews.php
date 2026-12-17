<?php

namespace App\Console\Commands;

use App\Models\NewsArticle;
use App\Services\ArticleEnricher;
use App\Services\MlClient;
use Illuminate\Console\Command;
use Throwable;

class EnrichNews extends Command
{
    protected $signature = 'news:enrich
        {--limit=500 : Most articles to embed and classify in one run}
        {--reclassify : Forget earlier predicted categories (after training a new topic model)}
        {--regroup : Rebuild all stories (after changing the story threshold)}';

    protected $description = 'Embed new articles, group them into stories and predict categories';

    public function handle(ArticleEnricher $enricher, MlClient $ml): int
    {
        if (! $ml->enabled()) {
            $this->warn('ML service disabled (ML_URL is empty)');

            return self::SUCCESS;
        }

        try {
            if ($this->option('reclassify')) {
                $reset = NewsArticle::query()
                    ->where(fn ($q) => $q->where('category_source', 'model')->orWhereNull('category_source'))
                    ->whereNotNull('category_model')
                    ->update(['category' => null, 'category_source' => null, 'category_confidence' => null, 'category_model' => null]);
                $this->info("Cleared {$reset} predicted categories");
            }

            $limit = (int) $this->option('limit');
            $this->info('Embedded: '.$enricher->embedPending($limit));
            if ($this->option('regroup')) {
                [$changed, $deleted] = $enricher->regroupStories();
                $this->info("Regrouped: {$changed} stories changed, {$deleted} AI summaries deleted (news:digest rewrites them)");
            }
            $this->info('Joined an existing story: '.$enricher->assignStories());
            $this->info('Categorized: '.$enricher->classifyPending($limit));
        } catch (Throwable $e) {
            report($e);
            $this->error('Enrichment failed: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
