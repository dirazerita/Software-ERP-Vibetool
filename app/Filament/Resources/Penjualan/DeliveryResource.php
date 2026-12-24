<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\DocumentResource;

class DeliveryResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $slug = 'surat-jalan';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 22;

    public static array $names = ['Surat jalan', 'Surat jalan'];

    public static string $type = 'pengiriman';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDelivery::route('/'),
            'create' => Pages\CreateDelivery::route('/baru'),
            'view' => Pages\ViewDelivery::route('/{record}'),
            'edit' => Pages\EditDelivery::route('/{record}/ubah'),
        ];
    }
}
