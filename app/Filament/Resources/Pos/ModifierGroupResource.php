<?php

namespace App\Filament\Resources\Pos;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductCategory;
use Filament\Forms\Components\Select;

class ModifierGroupResource extends ErpResource
{
    protected static ?string $model = ModifierGroup::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-vertical';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Restoran';

    public static int $order = 46;

    public static array $names = ['Pilihan menu', 'Pilihan menu'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search()->help('Misalnya Tingkat pedas atau Topping.'),
            F::num('min_pick', 'Paling sedikit')->default(0)->help('Isi 1 bila wajib dipilih.'),
            F::num('max_pick', 'Paling banyak')->default(1),
            F::tags('product_ids', 'Untuk menu')->form()->tune(fn ($c) => Select::make('product_ids')->label('Untuk menu')->multiple()->searchable()->options(fn () => Product::where('is_sold', true)->orderBy('name')->limit(500)->pluck('name', 'id'))),
            F::tags('category_ids', 'Untuk kategori')->form()->tune(fn ($c) => Select::make('category_ids')->label('Untuk kategori')->multiple()->options(fn () => ProductCategory::orderBy('name')->pluck('name', 'id'))),
            F::bool('is_active', 'Aktif')->default(true),
            F::json('options', 'Pilihan', [F::text('nama', 'Nama')->req(), F::money('harga', 'Tambahan harga')->default(0)]),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListModifierGroup::route('/'),
            'create' => Pages\CreateModifierGroup::route('/baru'),
            'edit' => Pages\EditModifierGroup::route('/{record}/ubah'),
        ];
    }
}
