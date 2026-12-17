<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SearchClick extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['news_article_id', 'position'];
}
