<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_articles', function (Blueprint $table) {
            // One of config('news.categories'), or null when unknown.
            $table->string('category', 32)->nullable()->index();
            // Where the label came from: "source" (the feed said so) or "model"
            // (predicted). Only "source" labels are used to train the model.
            $table->string('category_source', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('news_articles', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn(['category', 'category_source']);
        });
    }
};
