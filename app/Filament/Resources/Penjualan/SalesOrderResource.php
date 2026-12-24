<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\DocumentResource;

class SalesOrderResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $slug = 'pesanan-jual';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 21;

    public static array $names = ['Pesanan penjualan', 'Pesanan'];

    public static string $type = 'pesanan_jual';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSalesOrder::route('/'),
            'create' => Pages\CreateSalesOrder::route('/baru'),
            'view' => Pages\ViewSalesOrder::route('/{record}'),
            'edit' => Pages\EditSalesOrder::route('/{record}/ubah'),
        ];
    }
}
