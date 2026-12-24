<?php

namespace App\Models;

class KbArticle extends BaseModel
{
    protected $table = 'kb_articles';

    protected $casts = [
        'is_public' => 'boolean',
        'views' => 'integer',
    ];
}
