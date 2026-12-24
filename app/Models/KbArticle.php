<?php

namespace App\Models;

class KbArticle extends BaseModel
{
    protected $table = 'kb_articles';

    protected $attributes = [
        'is_public' => true,
        'views' => 0,
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'views' => 'integer',
    ];
}
