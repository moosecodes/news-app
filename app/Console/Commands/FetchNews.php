<?php

namespace App\Console\Commands;

use App\Services\NewsFetcher;
use Illuminate\Console\Command;

class FetchNews extends Command
{
    protected $signature = 'news:fetch';

    protected $description = 'Fetch the latest headlines from the news APIs';

    public function handle(NewsFetcher $fetcher): int
    {
        $results = $fetcher->fetch();

        foreach ($results as $source => $saved) {
            $saved === null
                ? $this->error("{$source}: failed (see the log)")
                : $this->info("{$source}: {$saved} new articles");
        }

        return in_array(null, $results, true) ? self::FAILURE : self::SUCCESS;
    }
}
