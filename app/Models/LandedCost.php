<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LandedCost extends BaseModel
{
    protected $table = 'landed_costs';

    protected $attributes = [
        'method' => 'nilai',
        'status' => 'draft',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
    ];

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'receipt_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }
}
