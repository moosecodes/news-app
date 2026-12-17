<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Refresh headlines every 3 hours: 8 requests a day per API, well
        // inside the free plans (newsapi.org 100/day, newsdata.io 200/day).
        $schedule->command('news:fetch')
            ->everyThreeHours()
            ->withoutOverlapping();

        // Embed, group and categorize new articles (ML service). Frequent and
        // cheap: it only processes articles that still need it.
        $schedule->command('news:enrich')
            ->everyFiveMinutes()
            ->withoutOverlapping();

        // AI writing (Claude API; does nothing without ANTHROPIC_API_KEY):
        // summaries of stories several outlets cover, and the briefing.
        $schedule->command('news:digest')
            ->everyFifteenMinutes()
            ->withoutOverlapping();
        $schedule->command('news:digest --briefing')
            ->twiceDaily(7, 17)
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
