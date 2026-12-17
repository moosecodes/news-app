<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Anonymous search logs (no user id, no IP): which queries people type, what
 * was shown and which results they opened. Used to evaluate search quality.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_queries', function (Blueprint $table) {
            $table->id();
            $table->string('query', 100);
            $table->string('mode', 16);
            $table->json('result_ids');
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('search_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('search_query_id')->constrained()->cascadeOnDelete();
            $table->foreignId('news_article_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_clicks');
        Schema::dropIfExists('search_queries');
    }
};
