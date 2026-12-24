<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankLink extends BaseModel
{
    protected $table = 'bank_links';

    protected $attributes = ['provider' => 'moota'];

    protected $casts = ['synced_at' => 'datetime'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }
}
