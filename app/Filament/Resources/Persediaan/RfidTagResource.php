<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\RfidTag;

class RfidTagResource extends ErpResource
{
    protected static ?string $model = RfidTag::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'RFID dan timbangan';

    public static int $order = 50;

    public static array $names = ['Tag RFID', 'Tag RFID'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('epc', 'Kode EPC')->req()->search(),
            F::rel('product_id', 'Produk', 'product')->filter()->search(),
            F::text('lot_number', 'Lot/seri'),
            F::num('qty', 'Isi')->default(1)->help('Jumlah barang yang diwakili satu tag, misalnya isi satu karton.'),
            F::rel('asset_id', 'Aset', 'asset')->form(),
            F::rel('warehouse_id', 'Gudang', 'warehouse')->filter(),
            F::rel('location_id', 'Rak', 'location', 'code'),
            F::datetime('last_seen_at', 'Terakhir terbaca')->list(),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageRfidTag::route('/'),
        ];
    }
}
