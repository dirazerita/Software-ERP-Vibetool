<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Consignment;
use App\Services\ConsignmentService;
use App\Services\StockService;
use App\Support\Perm;
use Illuminate\Database\Eloquent\Model;

class ConsignmentResource extends ErpResource
{
    protected static ?string $model = Consignment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Konsinyasi';

    public static int $order = 40;

    public static array $names = ['Konsinyasi', 'Konsinyasi'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::select('kind', 'Jenis', ConsignmentService::KINDS)->req()->filter()->tune(fn ($c) => $c->live()),
            F::rel('partner_id', 'Mitra', 'partner')->req()->filter()->search(),
            F::rel('warehouse_id', 'Gudang kita', 'warehouse', 'name', fn ($q) => $q->where('kind', '!=', 'konsinyasi'))->default(fn () => StockService::defaultWarehouse()),
            F::pct('commission', 'Komisi mitra')->default(0)->help('Hanya untuk laporan penjualan mitra. Dipotong dari harga jual.'),
            F::rel('document_id', 'Faktur', 'document', 'number')->list(),
            F::status(['draft' => 'Draf', 'selesai' => 'Selesai', 'batal' => 'Batal']),
            F::area('notes', 'Catatan'),
            F::lines('lines', 'Barang', [
                F::rel('product_id', 'Produk', 'product', 'name', fn ($q) => $q->where('type', 'stok'))->req(),
                F::num('qty', 'Jumlah')->req()->span(110),
                F::money('price', 'Harga')->span(150)->help('Harga jual di toko mitra, atau harga setor untuk barang titipan. Kosongkan untuk harga bawaan.'),
                F::text('lot_number', 'Lot/seri')->span(140),
            ]),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function viewActions(): array
    {
        $can = fn () => Perm::can('persediaan', 'proses');

        return [
            Act::make('proses', 'Proses', 'heroicon-m-check', fn (Consignment $record) => ConsignmentService::post($record), null, 'success', [], 'Stok berubah, dan laporan penjualan langsung menjadi faktur.')->visible(fn (Consignment $record) => $can() && $record->status === 'draft'),
            Act::make('hitung', 'Isi dari penjualan', 'heroicon-m-calculator', fn (Consignment $record) => ConsignmentService::fill($record), 'Barang titipan yang terjual sudah diisikan.', 'primary')->visible(fn (Consignment $record) => $can() && $record->status === 'draft' && $record->kind === 'setor'),
            Act::make('batal', 'Batalkan', 'heroicon-m-x-mark', fn (Consignment $record) => ConsignmentService::cancel($record), 'Konsinyasi dibatalkan.', 'danger', [], true)->visible(fn (Consignment $record) => $can() && $record->status !== 'batal'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConsignment::route('/'),
            'create' => Pages\CreateConsignment::route('/baru'),
            'view' => Pages\ViewConsignment::route('/{record}'),
            'edit' => Pages\EditConsignment::route('/{record}/ubah'),
        ];
    }
}
