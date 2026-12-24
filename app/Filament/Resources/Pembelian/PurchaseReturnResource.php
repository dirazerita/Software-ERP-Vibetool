<?php

namespace App\Filament\Resources\Pembelian;

use App\Erp\DocumentResource;

class PurchaseReturnResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-right';

    protected static ?string $slug = 'retur-beli';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 25;

    public static array $names = ['Retur pembelian', 'Retur'];

    public static string $type = 'retur_beli';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchaseReturn::route('/'),
            'create' => Pages\CreatePurchaseReturn::route('/baru'),
            'view' => Pages\ViewPurchaseReturn::route('/{record}'),
            'edit' => Pages\EditPurchaseReturn::route('/{record}/ubah'),
        ];
    }
}
