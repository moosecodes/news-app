<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorySummary extends Model
{
    protected $primaryKey = 'story_id';

    public $incrementing = false;

    protected $fillable = ['story_id', 'summary', 'source_count', 'article_ids', 'model'];

    protected $casts = ['article_ids' => 'array'];
}
