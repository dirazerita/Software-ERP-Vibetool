<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\DocumentResource;

class InvoiceResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $slug = 'faktur-jual';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 23;

    public static array $names = ['Faktur penjualan', 'Faktur'];

    public static string $type = 'faktur_jual';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoice::route('/'),
            'create' => Pages\CreateInvoice::route('/baru'),
            'view' => Pages\ViewInvoice::route('/{record}'),
            'edit' => Pages\EditInvoice::route('/{record}/ubah'),
        ];
    }
}
