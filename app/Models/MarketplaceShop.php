<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketplaceShop extends BaseModel
{
    protected $table = 'marketplace_shops';

    // Token toko tidak boleh masuk jejak perubahan.
    protected bool $audit = false;

    protected $hidden = ['access_token', 'refresh_token', 'cipher', 'options'];

    protected $attributes = ['status' => 'aktif', 'pull_orders' => true, 'post_orders' => true, 'push_stock' => false, 'pull_chats' => false];

    protected $casts = [
        'access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'options' => 'encrypted:array', 'chats_synced_at' => 'datetime', 'pull_chats' => 'boolean', 'expires_at' => 'datetime', 'refresh_expires_at' => 'datetime', 'orders_synced_at' => 'datetime', 'stock_synced_at' => 'datetime',
        'pull_orders' => 'boolean', 'post_orders' => 'boolean', 'push_stock' => 'boolean',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MarketplaceItem::class, 'marketplace_shop_id');
    }
}
