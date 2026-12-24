<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\CostCenter;

class CostCenterResource extends ErpResource
{
    protected static ?string $model = CostCenter::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Data master';

    public static int $order = 62;

    public static array $names = ['Pusat biaya', 'Pusat biaya'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->req(),
            F::text('name', 'Nama')->req()->search(),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCostCenter::route('/'),
        ];
    }
}
