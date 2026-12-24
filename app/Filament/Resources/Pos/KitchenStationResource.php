<?php

namespace App\Filament\Resources\Pos;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\KitchenStation;
use App\Models\ProductCategory;
use Filament\Forms\Components\Select;

class KitchenStationResource extends ErpResource
{
    protected static ?string $model = KitchenStation::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-fire';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Restoran';

    public static int $order = 47;

    public static array $names = ['Bagian dapur', 'Bagian dapur'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::tags('category_ids', 'Kategori menu')->form()->help('Menu dari kategori ini masuk ke bagian ini. Kosongkan untuk menerima semua sisanya.')->tune(fn ($c) => Select::make('category_ids')->label('Kategori menu')->multiple()->options(fn () => ProductCategory::orderBy('name')->pluck('name', 'id'))->helperText('Menu dari kategori ini masuk ke bagian ini. Kosongkan untuk menerima semua sisanya.')),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageKitchenStation::route('/'),
        ];
    }
}
