<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Unit;

class UnitResource extends ErpResource
{
    protected static ?string $model = Unit::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Produk';

    public static int $order = 12;

    public static array $names = ['Satuan', 'Satuan'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->req()->search(),
            F::text('name', 'Nama')->req()->search(),
            F::text('coretax_code', 'Kode satuan Coretax')->help('Contoh UM.0021 untuk Piece.'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageUnit::route('/'),
        ];
    }
}
