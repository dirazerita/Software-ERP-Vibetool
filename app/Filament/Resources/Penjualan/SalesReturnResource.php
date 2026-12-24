<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\DocumentResource;

class SalesReturnResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-left';

    protected static ?string $slug = 'retur-jual';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 24;

    public static array $names = ['Retur penjualan', 'Retur'];

    public static string $type = 'retur_jual';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSalesReturn::route('/'),
            'create' => Pages\CreateSalesReturn::route('/baru'),
            'view' => Pages\ViewSalesReturn::route('/{record}'),
            'edit' => Pages\EditSalesReturn::route('/{record}/ubah'),
        ];
    }
}
