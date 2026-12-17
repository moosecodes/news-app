<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_articles', function (Blueprint $table) {
            // 384 float32 values (1536 bytes), L2-normalized; see App\Support\Vector.
            $table->binary('embedding')->nullable();
            $table->string('embedding_model', 64)->nullable()->index();
            // Articles about the same news event share a story_id: the id of
            // the first article of the story.
            $table->unsignedBigInteger('story_id')->nullable()->index();
            // For predicted categories (category_source = "model").
            $table->float('category_confidence')->nullable();
            $table->string('category_model', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('news_articles', function (Blueprint $table) {
            $table->dropIndex(['embedding_model']);
            $table->dropIndex(['story_id']);
            $table->dropColumn(['embedding', 'embedding_model', 'story_id', 'category_confidence', 'category_model']);
        });
    }
};
