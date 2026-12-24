<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\PriceList;

class PriceListResource extends ErpResource
{
    protected static ?string $model = PriceList::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Data master';

    public static int $order = 61;

    public static array $names = ['Daftar harga', 'Daftar harga'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::pct('percent', 'Ubah semua harga')->default(0)->help('Contoh -5 untuk diskon 5% dari harga normal, bila produk tidak ada di rincian.'),
            F::date('starts_at', 'Mulai'),
            F::date('ends_at', 'Sampai'),
            F::bool('is_active', 'Aktif')->default(true),
            F::lines('items', 'Harga khusus dan harga bertingkat', [
                F::rel('product_id', 'Produk', 'product')->req(),
                F::num('min_qty', 'Jumlah minimal')->default(1)->span(130),
                F::money('price', 'Harga')->span(170),
                F::pct('discount', 'Diskon %')->default(0)->span(110),
            ]),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPriceList::route('/'),
            'create' => Pages\CreatePriceList::route('/baru'),
            'edit' => Pages\EditPriceList::route('/{record}/ubah'),
        ];
    }
}
