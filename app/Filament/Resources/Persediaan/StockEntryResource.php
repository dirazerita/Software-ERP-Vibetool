<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\StockEntry;
use App\Services\StockService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

class StockEntryResource extends ErpResource
{
    protected static ?string $model = StockEntry::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $slug = 'transaksi-stok';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Mutasi';

    public static int $order = 20;

    public static array $names = ['Transaksi stok', 'Mutasi, penyesuaian, opname'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::select('type', 'Jenis', ['transfer' => 'Pindah gudang/rak', 'opname' => 'Stok opname', 'masuk' => 'Penyesuaian masuk', 'keluar' => 'Penyesuaian keluar'])->req()->default('transfer')->filter()->tune(fn ($c) => $c->live()),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::rel('warehouse_id', 'Gudang', 'warehouse')->req()->filter()->default(fn () => StockService::defaultWarehouse())->tune(fn ($c) => $c->live()),
            F::rel('to_warehouse_id', 'Gudang tujuan', 'toWarehouse')->tune(fn ($c) => $c->visible(fn (Get $get) => $get('type') === 'transfer')->required(fn (Get $get) => $get('type') === 'transfer')->live()),
            F::rel('account_id', 'Akun lawan', 'account', 'name', fn ($q) => $q->where('is_group', false))->form()->tune(fn ($c) => $c->visible(fn (Get $get) => $get('type') !== 'transfer')->helperText('Kosongkan untuk akun Selisih stok.')),
            F::text('reason', 'Alasan'),
            F::status(['draft' => 'Draf', 'selesai' => 'Diposting']),
            F::lines('lines', 'Barang', [
                F::rel('product_id', 'Produk', 'product', 'name', fn ($q) => $q->where('type', 'stok'))->req(),
                F::num('qty', 'Jumlah')->req()->span(120),
                F::select('location_id', 'Rak asal', [])->span(130)->opts(fn (Get $get) => StockService::locationOptions($get('../../warehouse_id'))),
                F::select('to_location_id', 'Rak tujuan', [])->span(130)->opts(fn (Get $get) => StockService::locationOptions($get('../../to_warehouse_id') ?: $get('../../warehouse_id'))),
                F::text('lot_number', 'Lot/seri')->span(140),
                F::date('expired_at', 'Kedaluwarsa')->span(150),
                F::money('unit_cost', 'Modal satuan')->span(140),
            ])->req(),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function rowActions(): array
    {
        return [static::postAction()];
    }

    public static function postAction(): Action
    {
        return Act::make('posting', 'Posting', 'heroicon-m-check', fn (StockEntry $record) => StockService::postEntry($record), 'Stok sudah diperbarui.', 'success', [], 'Stok dan jurnal akan langsung berubah.')
            ->visible(fn (StockEntry $record) => $record->status === 'draft' && Perm::can('persediaan', 'proses'));
    }

    public static function viewActions(): array
    {
        return [
            static::postAction(),
            Action::make('cetak')->label('Cetak')->icon('heroicon-m-printer')->color('gray')->url(fn (StockEntry $record) => route('cetak.stok', $record))->openUrlInNewTab(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockEntry::route('/'),
            'create' => Pages\CreateStockEntry::route('/baru'),
            'view' => Pages\ViewStockEntry::route('/{record}'),
            'edit' => Pages\EditStockEntry::route('/{record}/ubah'),
        ];
    }
}
