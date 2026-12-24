<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Picking;
use App\Services\StockService;
use App\Services\WarehouseService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

class PickingResource extends ErpResource
{
    protected static ?string $model = Picking::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $slug = 'tugas-gudang';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Mutasi';

    public static int $order = 21;

    public static array $names = ['Tugas gudang', 'Ambil, kemas, simpan'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::select('kind', 'Jenis', ['ambil' => 'Ambil barang (picking)', 'kemas' => 'Kemas (packing)', 'simpan' => 'Simpan ke rak (putaway)'])->req()->filter(),
            F::rel('document_id', 'Dokumen', 'document', 'number', fn ($q) => $q->whereIn('type', ['pesanan_jual', 'pengiriman', 'penerimaan'])->latest('id')),
            F::rel('warehouse_id', 'Gudang', 'warehouse')->req()->filter(),
            F::rel('assignee_id', 'Petugas', 'assignee')->filter(),
            F::text('courier', 'Kurir'),
            F::text('tracking_no', 'No. resi')->search(),
            F::num('packages', 'Koli')->default(1),
            F::num('weight', 'Berat (kg)')->form(),
            F::status(['draft' => 'Antre', 'selesai' => 'Selesai']),
            F::area('notes', 'Catatan'),
            F::lines('lines', 'Barang', [
                F::rel('product_id', 'Produk', 'product')->req(),
                F::select('location_id', 'Rak', [])->opts(fn (Get $get) => StockService::locationOptions($get('../../warehouse_id')))->span(140),
                F::text('lot_number', 'Lot/seri')->span(150),
                F::num('qty', 'Diminta')->req()->span(110),
                F::num('done_qty', 'Selesai')->default(0)->span(110),
            ]),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function rowActions(): array
    {
        return [Act::make('selesai', 'Selesai', 'heroicon-m-check', fn (Picking $record) => WarehouseService::finish($record), 'Tugas gudang selesai.', 'success', [], true)->visible(fn (Picking $record) => $record->status === 'draft' && Perm::can('persediaan', 'proses'))];
    }

    public static function viewActions(): array
    {
        return [...static::rowActions(), Action::make('cetak')->label('Cetak')->icon('heroicon-m-printer')->color('gray')->url(fn (Picking $record) => route('cetak.gudang', $record))->openUrlInNewTab()];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPicking::route('/'),
            'create' => Pages\CreatePicking::route('/baru'),
            'view' => Pages\ViewPicking::route('/{record}'),
            'edit' => Pages\EditPicking::route('/{record}/ubah'),
        ];
    }
}
