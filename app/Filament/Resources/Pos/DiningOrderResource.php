<?php

namespace App\Filament\Resources\Pos;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\DiningOrder;
use App\Services\RestaurantService;

class DiningOrderResource extends ErpResource
{
    protected static ?string $model = DiningOrder::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Restoran';

    public static int $order = 44;

    public static array $names = ['Pesanan meja', 'Riwayat pesanan meja'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search(),
            F::datetime('opened_at', 'Dibuka'),
            F::rel('dining_table_id', 'Meja', 'diningTable', 'code')->filter(),
            F::select('kind', 'Jenis', RestaurantService::KINDS)->filter(),
            F::text('customer_name', 'Nama tamu')->search(),
            F::num('guests', 'Tamu'),
            F::select('source', 'Dari', ['kasir' => 'Kasir', 'qr' => 'QR tamu']),
            F::status(['buka' => 'Berjalan', 'selesai' => 'Lunas', 'batal' => 'Batal']),
            F::rel('document_id', 'Struk', 'document', 'number'),
            F::datetime('closed_at', 'Ditutup')->more(),
            F::lines('items', 'Menu', [F::text('name', 'Menu'), F::num('qty', 'Jumlah'), F::text('note', 'Catatan'), F::select('status', 'Status', RestaurantService::STEPS)]),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDiningOrder::route('/'),
            'view' => Pages\ViewDiningOrder::route('/{record}'),
        ];
    }
}
