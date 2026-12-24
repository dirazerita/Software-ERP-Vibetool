<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Warehouse;

class WarehouseResource extends ErpResource
{
    protected static ?string $model = Warehouse::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Gudang';

    public static int $order = 40;

    public static array $names = ['Gudang', 'Gudang'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->req(),
            F::text('name', 'Nama')->req()->search(),
            F::select('kind', 'Jenis', ['normal' => 'Normal', 'transit' => 'Dalam perjalanan', 'konsinyasi' => 'Titipan di toko lain', 'reject' => 'Barang reject', 'dropship' => 'Kiriman langsung pemasok'])->default('normal')->req()->filter(),
            F::rel('branch_id', 'Cabang', 'branch')->filter(),
            F::area('address', 'Alamat'),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageWarehouse::route('/'),
        ];
    }
}
