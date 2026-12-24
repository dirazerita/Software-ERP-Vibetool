<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Account extends BaseModel
{
    protected $table = 'accounts';

    protected $casts = [
        'is_group' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }
}
