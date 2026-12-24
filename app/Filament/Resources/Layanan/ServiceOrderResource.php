<?php

namespace App\Filament\Resources\Layanan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\ServiceOrder;
use App\Services\ProjectService;
use App\Support\Perm;
use Filament\Forms\Components\Toggle;
use Illuminate\Database\Eloquent\Model;

class ServiceOrderResource extends ErpResource
{
    protected static ?string $model = ServiceOrder::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    public static ?string $module = 'layanan';

    public static ?string $cluster_ = 'Servis dan sewa';

    public static int $order = 20;

    public static array $names = ['Servis lapangan', 'Servis lapangan'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::text('title', 'Pekerjaan')->req()->search(),
            F::rel('partner_id', 'Pelanggan', 'partner')->req()->filter(),
            F::datetime('scheduled_at', 'Jadwal')->req()->default(fn () => now()->addDay())->filter(),
            F::rel('employee_id', 'Teknisi', 'employee')->filter(),
            F::text('serial_number', 'No. seri barang')->form(),
            F::money('fee', 'Biaya jasa')->default(0),
            F::area('address', 'Alamat'),
            F::area('description', 'Keluhan/instruksi'),
            F::json('checklist', 'Daftar periksa', [F::text('nama', 'Langkah')->req(), F::bool('selesai', 'Selesai')->span(100), F::text('catatan', 'Catatan')]),
            F::lines('parts', 'Suku cadang', [F::rel('product_id', 'Produk', 'product')->req(), F::num('qty', 'Jumlah')->req()->default(1)->span(120), F::money('price', 'Harga')->default(0)->span(170)]),
            F::area('result', 'Hasil'),
            F::status(['dijadwalkan' => 'Dijadwalkan', 'dikerjakan' => 'Dikerjakan', 'selesai' => 'Selesai', 'batal' => 'Batal']),
        ];
    }

    public static function locked(Model $record): bool
    {
        return in_array($record->status, ['selesai', 'batal'], true);
    }

    public static function viewActions(): array
    {
        $can = fn () => Perm::can('layanan', 'proses');

        return [
            Act::make('mulai', 'Mulai', 'heroicon-m-play', fn (ServiceOrder $record) => $record->update(['status' => 'dikerjakan', 'started_at' => now()]) ? 'Pekerjaan dimulai.' : null, null, 'info')->visible(fn (ServiceOrder $record) => $can() && $record->status === 'dijadwalkan'),
            Act::make('selesai', 'Selesai & tagih', 'heroicon-m-check', fn (ServiceOrder $record, array $data) => ProjectService::finishService($record, (bool) $data['faktur'])?->number.' Servis selesai.', null, 'success', [Toggle::make('faktur')->label('Buat faktur dan keluarkan suku cadang')->default(true)])->visible(fn (ServiceOrder $record) => $can() && in_array($record->status, ['dijadwalkan', 'dikerjakan'], true)),
            Act::make('batal', 'Batalkan', 'heroicon-m-x-mark', fn (ServiceOrder $record) => $record->update(['status' => 'batal']) ? 'Dibatalkan.' : null, null, 'danger', [], true)->visible(fn (ServiceOrder $record) => $can() && $record->status === 'dijadwalkan'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListServiceOrder::route('/'),
            'create' => Pages\CreateServiceOrder::route('/baru'),
            'view' => Pages\ViewServiceOrder::route('/{record}'),
            'edit' => Pages\EditServiceOrder::route('/{record}/ubah'),
        ];
    }
}
