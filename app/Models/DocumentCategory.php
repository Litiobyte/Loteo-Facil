<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentCategory extends Model
{
    protected $guarded = ['id', 'community_id'];

    protected $attributes = ['community_id' => 1];

    /** @return array<int, string> */
    public static function options(): array
    {
        return static::query()->where('community_id', 1)->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all();
    }
}
