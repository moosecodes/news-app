<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * First-party analytics. Everything is stored as per-day counters, never as a
 * visitor's own trail: a heatmap cell knows how often the mouse was there, not
 * whose mouse it was. Rows older than analytics.retention_days are pruned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_page_views', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('path', 191);
            $table->string('device', 8);
            $table->string('referrer', 100)->default(''); // host only; '' = direct or internal
            $table->unsignedInteger('views')->default(0);
            // Views whose visitor accepted mouse tracking (for time per view).
            $table->unsignedInteger('tracked_views')->default(0);
            $table->unique(['day', 'path', 'device', 'referrer'], 'apv_unique');
        });

        // One row per visitor per day. The hash uses a salt that changes every
        // day, so the same person can't be followed from one day to the next.
        Schema::create('analytics_visitors', function (Blueprint $table) {
            $table->date('day');
            $table->char('hash', 64);
            $table->primary(['day', 'hash']);
        });

        Schema::create('analytics_heatmap_cells', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('path', 191);
            $table->string('device', 8);
            $table->string('kind', 5); // move (one sample per 250 ms) or click
            $table->unsignedTinyInteger('x'); // 0-99: share of the content width
            $table->unsignedSmallInteger('y'); // 10 px rows from the top of the page
            $table->unsignedInteger('hits')->default(0);
            $table->unique(['day', 'path', 'device', 'kind', 'x', 'y'], 'ahc_unique');
            $table->index(['path', 'device', 'kind', 'day'], 'ahc_lookup');
        });

        Schema::create('analytics_link_clicks', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('path', 191);
            $table->char('href_hash', 40);
            $table->string('href', 500);
            $table->string('label', 120)->default('');
            $table->unsignedBigInteger('news_article_id')->nullable();
            $table->unsignedInteger('clicks')->default(0);
            $table->unique(['day', 'path', 'href_hash'], 'alc_unique');
        });

        Schema::create('analytics_scroll_depths', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('path', 191);
            $table->string('device', 8);
            $table->unsignedTinyInteger('bucket'); // 0-10: furthest tenth of the page reached
            $table->unsignedInteger('hits')->default(0);
            $table->unique(['day', 'path', 'device', 'bucket'], 'asd_unique');
        });

        Schema::create('analytics_consents', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('choice', 8); // granted or denied
            $table->unsignedInteger('hits')->default(0);
            $table->unique(['day', 'choice'], 'ac_unique');
        });

        Schema::create('admin_insights', function (Blueprint $table) {
            $table->id();
            $table->string('model', 64);
            $table->unsignedSmallInteger('days');
            $table->json('report');
            $table->json('anomalies');
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_insights');
        Schema::dropIfExists('analytics_consents');
        Schema::dropIfExists('analytics_scroll_depths');
        Schema::dropIfExists('analytics_link_clicks');
        Schema::dropIfExists('analytics_heatmap_cells');
        Schema::dropIfExists('analytics_visitors');
        Schema::dropIfExists('analytics_page_views');
    }
};
