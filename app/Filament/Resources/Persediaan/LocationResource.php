<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Location;

class LocationResource extends ErpResource
{
    protected static ?string $model = Location::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Gudang';

    public static int $order = 41;

    public static array $names = ['Rak', 'Lokasi rak'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::rel('warehouse_id', 'Gudang', 'warehouse')->req()->filter(),
            F::text('code', 'Kode rak')->req()->search()->help('Contoh A-01-03.'),
            F::text('name', 'Nama'),
            F::text('zone', 'Zona'),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageLocation::route('/'),
        ];
    }
}
