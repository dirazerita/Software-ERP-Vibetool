<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Weighing;
use Filament\Actions\Action;

class WeighingResource extends ErpResource
{
    protected static ?string $model = Weighing::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'RFID dan timbangan';

    public static int $order = 52;

    public static array $names = ['Hasil timbang', 'Hasil timbang'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search(),
            F::date('date', 'Tanggal')->filter(),
            F::text('vehicle_plate', 'Nomor polisi')->search(),
            F::text('driver', 'Pengemudi')->more(),
            F::rel('partner_id', 'Mitra', 'partner')->filter(),
            F::rel('product_id', 'Produk', 'product')->filter(),
            F::num('gross', 'Bruto'),
            F::num('tare', 'Tara'),
            F::num('net', 'Neto')->total(),
            F::text('unit', 'Satuan'),
            F::rel('document_id', 'Dokumen', 'document', 'number'),
            F::status(['menunggu' => 'Menunggu timbang kedua', 'selesai' => 'Selesai', 'batal' => 'Batal']),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function viewActions(): array
    {
        return [Action::make('cetak')->label('Cetak tiket')->icon('heroicon-m-printer')->color('gray')->url(fn (Weighing $record) => route('cetak.timbang', $record))->openUrlInNewTab()];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWeighing::route('/'),
            'view' => Pages\ViewWeighing::route('/{record}'),
        ];
    }
}
