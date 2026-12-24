<?php

namespace App\Filament\Resources\Pembelian;

use App\Erp\DocumentResource;

class PurchaseRequestResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $slug = 'permintaan-beli';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 20;

    public static array $names = ['Permintaan pembelian', 'Permintaan'];

    public static string $type = 'permintaan_beli';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchaseRequest::route('/'),
            'create' => Pages\CreatePurchaseRequest::route('/baru'),
            'view' => Pages\ViewPurchaseRequest::route('/{record}'),
            'edit' => Pages\EditPurchaseRequest::route('/{record}/ubah'),
        ];
    }
}
