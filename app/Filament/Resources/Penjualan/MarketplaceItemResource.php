<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\MarketplaceItem;

class MarketplaceItemResource extends ErpResource
{
    protected static ?string $model = MarketplaceItem::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Marketplace';

    public static int $order = 44;

    public static array $names = ['Barang marketplace', 'Barang marketplace'];

    public static function fields(): array
    {
        return [
            F::rel('marketplace_shop_id', 'Toko', 'shop')->list()->filter(),
            F::text('name', 'Nama di marketplace')->list()->search(),
            F::text('sku', 'SKU')->list()->search(),
            F::rel('product_id', 'Produk di sini', 'product')->filter()->help('Terisi sendiri bila SKU-nya sama.'),
            F::num('sent_stock', 'Stok terkirim')->list(),
            F::datetime('sent_at', 'Dikirim')->list()->more(),
            F::text('error', 'Masalah')->list()->column(fn ($c) => $c->color('danger')),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMarketplaceItem::route('/')];
    }
}
