<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\StockMove;

class StockMoveResource extends ErpResource
{
    protected static ?string $model = StockMove::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-list-bullet';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Mutasi';

    public static int $order = 22;

    public static array $names = ['Kartu stok', 'Kartu stok'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::date('date', 'Tanggal')->filter(),
            F::rel('product_id', 'Produk', 'product')->filter()->search(),
            F::rel('warehouse_id', 'Gudang', 'warehouse')->filter(),
            F::rel('location_id', 'Rak', 'location', 'code')->more(),
            F::rel('lot_id', 'Lot/seri', 'lot', 'number'),
            F::select('kind', 'Jenis', ['kirim' => 'Kirim', 'terima' => 'Terima', 'transfer' => 'Pindah', 'opname' => 'Opname', 'masuk' => 'Masuk', 'keluar' => 'Keluar', 'retur_jual' => 'Retur jual', 'retur_beli' => 'Retur beli', 'produksi_pakai' => 'Bahan produksi', 'produksi_hasil' => 'Hasil produksi', 'mutu' => 'Gagal mutu', 'titip' => 'Konsinyasi', 'bongkar' => 'Bongkar barang', 'batal' => 'Pembatalan'])->filter(),
            F::num('qty', 'Jumlah')->total()->column(fn ($c) => $c->color(fn ($state) => $state < 0 ? 'danger' : 'success')),
            F::money('unit_cost', 'Modal'),
            F::money('value', 'Nilai')->total(),
            F::text('description', 'Keterangan')->search(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageStockMove::route('/'),
        ];
    }
}
