<?php

namespace App\Providers;

use App\Services\NewsWriter;
use App\Services\OpenAiNewsWriter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(NewsWriter::class, OpenAiNewsWriter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //        if (!$this->app->isLocal()) {
        //            $this->app['request']->server->set('HTTPS', true);
        //        }
    }
}
