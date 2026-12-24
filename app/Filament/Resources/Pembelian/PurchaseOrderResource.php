<?php

namespace App\Filament\Resources\Pembelian;

use App\Erp\DocumentResource;

class PurchaseOrderResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $slug = 'pesanan-beli';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 22;

    public static array $names = ['Pesanan pembelian', 'Pesanan'];

    public static string $type = 'pesanan_beli';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchaseOrder::route('/'),
            'create' => Pages\CreatePurchaseOrder::route('/baru'),
            'view' => Pages\ViewPurchaseOrder::route('/{record}'),
            'edit' => Pages\EditPurchaseOrder::route('/{record}/ubah'),
        ];
    }
}
