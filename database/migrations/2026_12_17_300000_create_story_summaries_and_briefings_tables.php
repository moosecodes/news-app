<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // AI summary of a story covered by several outlets (news_articles.story_id).
        Schema::create('story_summaries', function (Blueprint $table) {
            $table->unsignedBigInteger('story_id')->primary();
            $table->text('summary');
            // Outlets the summary was written from; rewritten when more join.
            $table->unsignedSmallInteger('source_count');
            $table->json('article_ids');
            $table->string('model', 64);
            $table->timestamps();
        });

        // Twice-daily AI briefing of the top stories.
        Schema::create('briefings', function (Blueprint $table) {
            $table->id();
            $table->string('edition', 32)->unique(); // e.g. 2026-12-17-morning
            $table->string('title');
            $table->json('items'); // [{story_id, article_id, text}]
            $table->string('model', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('briefings');
        Schema::dropIfExists('story_summaries');
    }
};
