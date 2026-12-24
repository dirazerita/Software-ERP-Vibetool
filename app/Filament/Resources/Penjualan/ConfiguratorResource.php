<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Configurator;
use App\Models\Product;
use App\Models\WorkCenter;
use App\Services\ConfiguratorService;

class ConfiguratorResource extends ErpResource
{
    protected static ?string $model = Configurator::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-puzzle-piece';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Konfigurator';

    public static int $order = 51;

    public static array $names = ['Aturan konfigurator', 'Aturan konfigurator'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::rel('product_id', 'Produk dasar', 'product')->req()->help('Barang jadi dan pajaknya mengikuti produk ini.'),
            F::money('base_price', 'Harga dasar')->default(0),
            F::bool('is_active', 'Aktif')->default(true),
            F::area('price_formula', 'Rumus harga')->help('Kosongkan untuk harga dasar ditambah harga pilihan. Yang bisa dipakai: harga_dasar, harga_pilihan, dan kode pertanyaan. Contoh: harga_dasar + panjang * lebar / 10000 * 250000'),
            F::area('description', 'Keterangan'),
            F::json('questions', 'Pertanyaan', [F::text('kode', 'Kode')->req()->span(130), F::text('tanya', 'Pertanyaan')->req(), F::select('jenis', 'Jenis', ['pilihan' => 'Pilihan', 'angka' => 'Angka', 'ya' => 'Ya atau tidak'])->req()->span(140), F::num('min', 'Paling kecil')->span(110), F::num('maks', 'Paling besar')->span(110), F::text('awal', 'Isi awal')->span(110)]),
            F::json('options', 'Pilihan jawaban', [F::text('kode', 'Kode pertanyaan')->req()->span(150), F::text('nama', 'Jawaban')->req(), F::money('harga', 'Tambahan harga')->span(150)->default(0)]),
            F::json('rules', 'Tolak bila', [F::text('bila', 'Rumus')->req(), F::text('pesan', 'Pesan')->req()])->help('Contoh rumus: bahan = \'kaca\' dan panjang > 180'),
            F::json('components', 'Bahan', [F::select('product_id', 'Bahan', [])->opts(fn () => Product::where('type', 'stok')->orderBy('name')->pluck('name', 'id'))->req(), F::text('jumlah', 'Rumus jumlah')->req(), F::text('bila', 'Hanya bila')]),
            F::json('operations', 'Proses', [F::text('nama', 'Proses')->req(), F::select('work_center_id', 'Pusat kerja', [])->opts(fn () => WorkCenter::orderBy('name')->pluck('name', 'id'))->req(), F::text('menit', 'Rumus menit')->req(), F::text('bila', 'Hanya bila')]),
        ];
    }

    public static function saving(array $data): array
    {
        return ConfiguratorService::check($data);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConfigurator::route('/'),
            'create' => Pages\CreateConfigurator::route('/baru'),
            'view' => Pages\ViewConfigurator::route('/{record}'),
            'edit' => Pages\EditConfigurator::route('/{record}/ubah'),
        ];
    }
}
