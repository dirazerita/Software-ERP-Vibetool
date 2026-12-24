<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiningOrder extends BaseModel
{
    protected $table = 'dining_orders';

    protected array $randomTokens = ['token'];

    protected $attributes = [
        'kind' => 'meja',
        'status' => 'buka',
        'source' => 'kasir',
        'guests' => 1,
    ];

    protected $casts = [
        'guests' => 'integer',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function posRegister(): BelongsTo
    {
        return $this->belongsTo(PosRegister::class, 'pos_register_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DiningItem::class, 'dining_order_id');
    }
}
