<?php

namespace App\Filament\Resources\Pembelian;

use App\Erp\DocumentResource;

class RfqResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $slug = 'rfq';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 21;

    public static array $names = ['Permintaan penawaran', 'RFQ'];

    public static string $type = 'rfq';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRfq::route('/'),
            'create' => Pages\CreateRfq::route('/baru'),
            'view' => Pages\ViewRfq::route('/{record}'),
            'edit' => Pages\EditRfq::route('/{record}/ubah'),
        ];
    }
}
