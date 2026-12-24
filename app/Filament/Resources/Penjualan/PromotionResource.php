<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Promotion;

class PromotionResource extends ErpResource
{
    protected static ?string $model = Promotion::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-gift';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Data master';

    public static int $order = 62;

    public static array $names = ['Promo', 'Promo'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama promo')->req()->search(),
            F::select('kind', 'Jenis', ['persen' => 'Diskon persen', 'nominal' => 'Potongan rupiah', 'gratis' => 'Beli X gratis Y'])->req()->default('persen'),
            F::num('value', 'Nilai diskon')->default(0),
            F::text('code', 'Kode voucher')->help('Kosongkan bila berlaku otomatis.'),
            F::rel('product_id', 'Khusus produk', 'product')->form(),
            F::rel('category_id', 'Khusus kategori', 'category')->form(),
            F::num('min_qty', 'Minimal jumlah')->default(0)->form(),
            F::money('min_amount', 'Minimal belanja')->default(0),
            F::rel('free_product_id', 'Barang gratis', 'freeProduct')->form(),
            F::num('free_qty', 'Jumlah gratis')->default(0)->form(),
            F::date('starts_at', 'Mulai'),
            F::date('ends_at', 'Sampai'),
            F::select('channel', 'Saluran', ['semua' => 'Semua', 'pos' => 'Kasir', 'toko' => 'Toko online'])->default('semua'),
            F::bool('is_active', 'Aktif')->default(true),
            F::num('used_count', 'Dipakai')->list(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePromotion::route('/'),
        ];
    }
}
