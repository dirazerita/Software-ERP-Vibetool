<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Disassembly;
use App\Services\DisassemblyService;
use App\Services\StockService;
use App\Support\Perm;
use Illuminate\Database\Eloquent\Model;

class DisassemblyResource extends ErpResource
{
    protected static ?string $model = Disassembly::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scissors';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Produksi';

    public static int $order = 24;

    public static array $names = ['Bongkar barang', 'Bongkar barang'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::rel('product_id', 'Barang yang dibongkar', 'product', 'name', fn ($q) => $q->where('type', 'stok'))->req()->search(),
            F::num('qty', 'Jumlah')->req()->default(1),
            F::text('lot_number', 'Lot/seri')->form(),
            F::rel('warehouse_id', 'Gudang', 'warehouse')->req()->default(fn () => StockService::defaultWarehouse()),
            F::money('cost', 'Nilai')->list(),
            F::status(['draft' => 'Draf', 'selesai' => 'Selesai', 'batal' => 'Batal']),
            F::area('notes', 'Catatan'),
            F::lines('lines', 'Hasil bongkar', [
                F::rel('product_id', 'Komponen', 'product', 'name', fn ($q) => $q->where('type', 'stok'))->req(),
                F::num('qty', 'Jumlah')->req()->span(120),
                F::pct('share', 'Porsi nilai')->span(130)->help('Bagian nilai barang asal. Kosongkan semua untuk dibagi menurut harga pokok komponen.'),
                F::text('lot_number', 'Lot/seri')->span(140),
            ])->help('Kosongkan untuk mengikuti BOM.'),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function saved(Model $record): void
    {
        $record->lines()->exists() || DisassemblyService::fromBom($record);
    }

    public static function viewActions(): array
    {
        $can = fn () => Perm::can('manufaktur', 'proses');

        return [
            Act::make('proses', 'Bongkar', 'heroicon-m-check', fn (Disassembly $record) => DisassemblyService::post($record), 'Barang dibongkar. Komponennya masuk ke stok.', 'success', [], true)->visible(fn (Disassembly $record) => $can() && $record->status === 'draft'),
            Act::make('batal', 'Batalkan', 'heroicon-m-x-mark', fn (Disassembly $record) => DisassemblyService::cancel($record), 'Pembongkaran dibatalkan.', 'danger', [], true)->visible(fn (Disassembly $record) => $can() && $record->status !== 'batal'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDisassembly::route('/'),
            'create' => Pages\CreateDisassembly::route('/baru'),
            'view' => Pages\ViewDisassembly::route('/{record}'),
            'edit' => Pages\EditDisassembly::route('/{record}/ubah'),
        ];
    }
}
