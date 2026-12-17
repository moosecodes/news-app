<?php

namespace App\Console\Commands;

use App\Services\NewsDigest;
use App\Services\NewsWriter;
use Illuminate\Console\Command;
use Throwable;

class WriteDigest extends Command
{
    protected $signature = 'news:digest
        {--briefing : Write the briefing for the current edition instead of story summaries}
        {--edition= : Briefing edition, e.g. 2026-12-17-morning}';

    protected $description = 'Write AI story summaries, or the twice-daily briefing (Claude API)';

    public function handle(NewsDigest $digest, NewsWriter $writer): int
    {
        if (! $writer->enabled()) {
            $this->warn('AI writing disabled (ANTHROPIC_API_KEY is not set)');

            return self::SUCCESS;
        }

        try {
            if ($this->option('briefing')) {
                $briefing = $digest->writeBriefing($this->option('edition') ?: NewsDigest::currentEdition());
                $this->info("Briefing {$briefing->edition}: ".count($briefing->items).' items');
            } else {
                $this->info('Story summaries written: '.$digest->summarizeStories());
            }
        } catch (Throwable $e) {
            report($e);
            $this->error('Writing failed: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
