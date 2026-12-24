<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankConnection extends BaseModel
{
    protected $table = 'bank_connections';

    // Kunci bank tidak boleh masuk jejak perubahan atau jawaban API.
    protected bool $audit = false;

    protected $hidden = ['client_secret', 'private_key'];

    protected $attributes = [
        'environment' => 'uji',
        'is_active' => true,
    ];

    protected $casts = [
        'client_secret' => 'encrypted',
        'private_key' => 'encrypted',
        'options' => 'array',
        'balance' => 'float',
        'balance_at' => 'datetime',
        'synced_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }
}
