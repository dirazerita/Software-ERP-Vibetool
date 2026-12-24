<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Product;
use App\Models\Unit;
use App\Services\CustomsService;
use App\Services\ProductService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;

class ProductResource extends ErpResource
{
    protected static ?string $model = Product::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?string $slug = 'produk';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Produk';

    public static int $order = 10;

    public static array $names = ['Produk', 'Produk & jasa'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::image('image', 'Gambar'),
            F::text('sku', 'SKU')->search()->help('Kosongkan untuk nomor otomatis.'),
            F::text('name', 'Nama')->req()->search(),
            F::text('barcode', 'Barcode')->search()->more(),
            F::text('hs_code', 'Pos tarif/HS')->more(),
            F::num('co2e', 'Emisi per satuan (kg CO2e)')->form()->help('Dari pemasok atau daftar faktor emisi. Untuk barang yang dibuat sendiri dihitung dari BOM.'),
            F::select('customs_category', 'Golongan kawasan berikat', CustomsService::CATEGORIES)->form()->help('Kosongkan bila perusahaan bukan kawasan berikat.'),
            F::select('type', 'Jenis', ['stok' => 'Barang berstok', 'habis' => 'Barang tanpa stok', 'jasa' => 'Jasa', 'paket' => 'Paket/bundel'])->req()->default('stok')->filter()->tune(fn ($c) => $c->live()),
            F::rel('category_id', 'Kategori', 'category')->filter(),
            F::rel('unit_id', 'Satuan', 'unit')->req()->default(fn () => Unit::orderBy('id')->value('id')),
            F::num('qty_on_hand', 'Stok')->list(),
            F::money('sale_price', 'Harga jual')->default(0),
            F::money('min_price', 'Harga jual minimum')->default(0)->form(),
            F::money('cost', 'Modal rata-rata')->list(),
            F::rel('tax_id', 'Pajak jual', 'tax')->form(),
            F::rel('purchase_tax_id', 'Pajak beli', 'purchaseTax')->form(),
            F::bool('is_sold', 'Dijual')->default(true)->form(),
            F::bool('is_purchased', 'Dibeli')->default(true)->form(),
            F::bool('is_manufactured', 'Diproduksi sendiri')->form()->filter(),
            F::bool('shop_visible', 'Tampil di toko online')->form(),
            F::bool('is_active', 'Aktif')->default(true)->filter(),
            F::select('valuation', 'Metode modal', ['rata' => 'Rata-rata', 'fifo' => 'FIFO'])->default('rata')->form()->section('Persediaan')->tune(fn ($c) => $c->disabled(fn (?Product $record) => (bool) $record?->qty_on_hand)),
            F::select('tracking', 'Pelacakan', ['tidak' => 'Tidak dilacak', 'lot' => 'Lot/batch', 'seri' => 'Nomor seri'])->default('tidak')->form()->section('Persediaan')->tune(fn ($c) => $c->disabled(fn (?Product $record) => (bool) $record?->qty_on_hand)),
            F::num('min_stock', 'Stok minimum')->default(0)->section('Persediaan')->more(),
            F::num('reorder_qty', 'Jumlah pesan ulang')->default(0)->form()->section('Persediaan'),
            F::num('lead_days', 'Waktu tunggu (hari)')->default(0)->form()->section('Persediaan'),
            F::rel('vendor_id', 'Pemasok utama', 'vendor', 'name', fn ($q) => $q->where('is_vendor', true))->form()->section('Persediaan'),
            F::num('weight', 'Berat (kg)')->form()->section('Persediaan'),
            F::num('warranty_months', 'Garansi (bulan)')->default(0)->form()->section('Persediaan'),
            F::bool('qc_required', 'Wajib periksa mutu')->form()->section('Persediaan'),
            F::rel('parent_id', 'Varian dari', 'parent')->form()->section('Varian dan keterangan'),
            F::kv('variant', 'Atribut varian')->section('Varian dan keterangan')->help('Contoh: Warna = Merah, Ukuran = L.'),
            F::area('description', 'Keterangan')->section('Varian dan keterangan'),
            F::lines('units', 'Satuan lain', [
                F::rel('unit_id', 'Satuan', 'unit')->req(),
                F::num('factor', 'Isi (satuan dasar)')->req()->default(1),
                F::text('barcode', 'Barcode'),
            ])->section('Satuan lain dan isi paket'),
            F::lines('kits', 'Isi paket', [
                F::rel('component_id', 'Produk', 'component')->req(),
                F::num('qty', 'Jumlah')->req()->default(1)->span(140),
            ])->section('Satuan lain dan isi paket'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'sku', 'barcode'];
    }

    public static function rowActions(): array
    {
        return [static::group([
            Action::make('label')->label('Cetak label barcode')->icon('heroicon-m-qr-code')->url(fn (Product $record) => route('cetak.label', ['ids' => $record->id, 'jumlah' => 12]))->openUrlInNewTab(),
            Act::make('varian', 'Buat varian', 'heroicon-m-squares-plus', fn (Product $record, array $data) => ProductService::variants($record, $data['atribut']).' varian dibuat.', null, 'gray', [
                Repeater::make('atribut')->label('Atribut')->schema([TextInput::make('nama')->label('Nama')->placeholder('Ukuran')->required(), TagsInput::make('nilai')->label('Pilihan')->placeholder('S, M, L')->required()])->columns(2)->minItems(1)->defaultItems(1),
            ])->visible(fn (Product $record) => ! $record->parent_id && Perm::can('persediaan', 'buat')),
            Act::make('harga', 'Ubah harga jual', 'heroicon-m-currency-dollar', fn (Product $record, array $data) => $record->update(['sale_price' => $data['harga']]) ? 'Harga diperbarui.' : null, null, 'gray', [TextInput::make('harga')->label('Harga jual baru')->numeric()->prefix('Rp')->required()])
                ->visible(fn () => Perm::can('persediaan', 'ubah')),
        ])];
    }

    public static function bulk(): array
    {
        return [
            Act::bulk('label', 'Cetak label', 'heroicon-m-qr-code', fn ($records) => redirect()->route('cetak.label', ['ids' => $records->pluck('id')->implode(','), 'jumlah' => 3])),
            Act::bulk('naikkan', 'Ubah harga massal', 'heroicon-m-arrow-trending-up', function ($records, array $data) {
                foreach ($records as $p) {
                    $p->update(['sale_price' => round($p->sale_price * (1 + $data['persen'] / 100) / max(1, $data['bulat'])) * max(1, $data['bulat'])]);
                }
            }, 'Harga diperbarui.', [TextInput::make('persen')->label('Naik/turun (%)')->numeric()->required(), TextInput::make('bulat')->label('Bulatkan ke kelipatan')->numeric()->default(100)->required()])->visible(fn () => Perm::can('persediaan', 'ubah')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProduct::route('/'),
            'create' => Pages\CreateProduct::route('/baru'),
            'view' => Pages\ViewProduct::route('/{record}'),
            'edit' => Pages\EditProduct::route('/{record}/ubah'),
        ];
    }
}
