<?php

namespace App\Filament\Resources\Pembelian;

use App\Erp\DocumentResource;

class BillResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-minus';

    protected static ?string $slug = 'faktur-beli';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 24;

    public static array $names = ['Faktur pembelian', 'Faktur pembelian'];

    public static string $type = 'faktur_beli';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBill::route('/'),
            'create' => Pages\CreateBill::route('/baru'),
            'view' => Pages\ViewBill::route('/{record}'),
            'edit' => Pages\EditBill::route('/{record}/ubah'),
        ];
    }
}
