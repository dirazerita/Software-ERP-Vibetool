<?php

namespace App\Filament\Resources\Pembelian;

use App\Erp\DocumentResource;

class GoodsReceiptResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-archive-box-arrow-down';

    protected static ?string $slug = 'penerimaan';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 23;

    public static array $names = ['Penerimaan barang', 'Penerimaan'];

    public static string $type = 'penerimaan';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGoodsReceipt::route('/'),
            'create' => Pages\CreateGoodsReceipt::route('/baru'),
            'view' => Pages\ViewGoodsReceipt::route('/{record}'),
            'edit' => Pages\EditGoodsReceipt::route('/{record}/ubah'),
        ];
    }
}
