<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\ProductionOrder;
use App\Services\ProductionService;
use App\Services\StockService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Illuminate\Database\Eloquent\Model;

class ProductionOrderResource extends ErpResource
{
    protected static ?string $model = ProductionOrder::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-8-tooth';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Produksi';

    public static int $order = 20;

    public static array $names = ['Perintah produksi', 'Perintah produksi'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::rel('product_id', 'Produk', 'product', 'name', fn ($q) => $q->where('is_manufactured', true))->req()->filter()->search(),
            F::rel('bom_id', 'BOM', 'bom', 'code')->form()->help('Kosongkan untuk memakai BOM aktif.'),
            F::num('qty', 'Jumlah')->req()->default(1),
            F::num('qty_produced', 'Jadi')->list(),
            F::num('qty_scrap', 'Gagal')->list(),
            F::date('planned_start', 'Mulai')->req()->default(fn () => now())->filter(),
            F::date('planned_end', 'Perkiraan selesai')->list(),
            F::date('due_date', 'Tenggat')->help('Dipakai jadwal otomatis. Kosongkan untuk mengikuti tanggal pesanan.'),
            F::rel('warehouse_id', 'Gudang bahan', 'warehouse')->form()->default(fn () => StockService::defaultWarehouse()),
            F::rel('output_warehouse_id', 'Gudang hasil', 'outputWarehouse')->form()->default(fn () => StockService::defaultWarehouse()),
            F::select('priority', 'Prioritas', [1 => 'Mendesak', 2 => 'Tinggi', 3 => 'Normal', 4 => 'Rendah'])->default(3),
            F::rel('document_id', 'Untuk pesanan', 'document', 'number', fn ($q) => $q->where('type', 'pesanan_jual')->latest('id'))->form(),
            F::text('lot_number', 'Nomor lot hasil')->form(),
            F::money('unit_cost', 'Biaya/unit')->list(),
            F::status(['draft' => 'Draf', 'direncanakan' => 'Direncanakan', 'berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'batal' => 'Batal']),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function viewActions(): array
    {
        $can = fn () => Perm::can('manufaktur', 'proses');

        return [
            Act::make('rencana', 'Rencanakan', 'heroicon-m-calendar', fn (ProductionOrder $record) => ProductionService::explode($record) ? 'Bahan dan jadwal sudah dihitung.' : null, null, 'primary')->visible(fn (ProductionOrder $record) => $can() && in_array($record->status, ['draft', 'direncanakan'], true)),
            Act::make('mulai', 'Mulai produksi', 'heroicon-m-play', fn (ProductionOrder $record) => ProductionService::start($record), 'Produksi dimulai.', 'info', [], true)->visible(fn (ProductionOrder $record) => $can() && $record->status === 'direncanakan'),
            Act::make('hasil', 'Catat hasil', 'heroicon-m-check-badge', fn (ProductionOrder $record, array $data) => ProductionService::finish($record, (float) $data['jadi'], (float) $data['gagal'], $data['lot'] ?? null, $data['kedaluwarsa'] ?? null, $data['tanggal'], (bool) $data['tutup']), 'Hasil produksi masuk ke gudang.', 'success', [
                TextInput::make('jadi')->label('Jumlah jadi')->numeric()->required()->default(fn (?ProductionOrder $record) => $record ? max(0, $record->qty - $record->qty_produced - $record->qty_scrap) : null),
                TextInput::make('gagal')->label('Jumlah gagal')->numeric()->default(0)->required(),
                TextInput::make('lot')->label('Nomor lot/seri hasil'),
                DatePicker::make('kedaluwarsa')->label('Kedaluwarsa'),
                DatePicker::make('tanggal')->label('Tanggal')->default(now())->required(),
                Toggle::make('tutup')->label('Tutup perintah ini walau jumlahnya belum penuh'),
            ])->visible(fn (ProductionOrder $record) => $can() && $record->status === 'berjalan'),
            Act::make('batal', 'Batalkan', 'heroicon-m-x-mark', fn (ProductionOrder $record) => $record->update(['status' => 'batal']) ? 'Perintah dibatalkan.' : null, null, 'danger', [], true)->visible(fn (ProductionOrder $record) => $can() && in_array($record->status, ['draft', 'direncanakan'], true)),
            Action::make('cetak')->label('Cetak SPK')->icon('heroicon-m-printer')->color('gray')->url(fn (ProductionOrder $record) => route('cetak.spk', $record))->openUrlInNewTab(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProductionOrder::route('/'),
            'create' => Pages\CreateProductionOrder::route('/baru'),
            'view' => Pages\ViewProductionOrder::route('/{record}'),
            'edit' => Pages\EditProductionOrder::route('/{record}/ubah'),
        ];
    }
}
