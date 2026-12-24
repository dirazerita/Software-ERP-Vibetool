<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\ProductCategory;

class ProductCategoryResource extends ErpResource
{
    protected static ?string $model = ProductCategory::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-folder';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Produk';

    public static int $order = 11;

    public static array $names = ['Kategori', 'Kategori produk'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::rel('parent_id', 'Induk', 'parent'),
            F::rel('inventory_account_id', 'Akun persediaan', 'inventoryAccount', 'name', fn ($q) => $q->where('subtype', 'persediaan')),
            F::rel('cogs_account_id', 'Akun HPP/beban', 'cogsAccount', 'name', fn ($q) => $q->where('type', 'beban')->where('is_group', false)),
            F::rel('income_account_id', 'Akun pendapatan', 'incomeAccount', 'name', fn ($q) => $q->where('type', 'pendapatan')->where('is_group', false)),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageProductCategory::route('/'),
        ];
    }
}
