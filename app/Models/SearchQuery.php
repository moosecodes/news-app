<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SearchQuery extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['query', 'mode', 'result_ids'];

    protected $casts = ['result_ids' => 'array'];

    public function clicks(): HasMany
    {
        return $this->hasMany(SearchClick::class);
    }
}
