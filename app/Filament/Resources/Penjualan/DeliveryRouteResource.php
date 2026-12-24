<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\DeliveryRoute;
use App\Models\Vehicle;
use App\Services\RouteService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

class DeliveryRouteResource extends ErpResource
{
    protected static ?string $model = DeliveryRoute::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Pengiriman';

    public static int $order = 41;

    public static array $names = ['Rute kirim', 'Rute kirim'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::rel('vehicle_id', 'Kendaraan', 'vehicle', 'plate')->filter(),
            F::rel('employee_id', 'Pengemudi', 'employee')->filter(),
            F::time('start_time', 'Berangkat')->default('08:00'),
            F::num('start_lat', 'Lintang awal')->form()->help('Kosongkan untuk memakai lokasi kantor di Pengaturan.'),
            F::num('start_lng', 'Bujur awal')->form(),
            F::num('distance', 'Jarak (km)')->list(),
            F::num('minutes', 'Menit')->list(),
            F::status(['draft' => 'Draf', 'jalan' => 'Di jalan', 'selesai' => 'Selesai']),
            F::area('notes', 'Catatan'),
            F::lines('stops', 'Tujuan', [
                F::text('name', 'Nama')->req(),
                F::text('address', 'Alamat'),
                F::num('lat', 'Lintang')->span(120),
                F::num('lng', 'Bujur')->span(120),
                F::num('weight', 'Berat (kg)')->span(100),
                F::time('open_at', 'Buka')->span(110),
                F::time('close_at', 'Tutup')->span(110),
            ]),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function saving(array $data): array
    {
        return RouteService::tidy($data);
    }

    public static function headerActions(): array
    {
        return [Act::make('susun', 'Susun rute otomatis', 'heroicon-m-sparkles', fn (array $data) => RouteService::plan($data), null, 'primary', [
            DatePicker::make('tanggal')->label('Tanggal kirim')->default(now())->required(),
            Select::make('surat')->label('Surat jalan')->multiple()->required()->options(fn () => RouteService::waiting())->helperText('Hanya surat jalan yang alamatnya sudah punya titik peta.'),
            Select::make('kendaraan')->label('Kendaraan')->multiple()->required()->options(fn () => Vehicle::where('status', 'aktif')->orderBy('plate')->pluck('plate', 'id')),
            TextInput::make('berangkat')->label('Jam berangkat')->type('time')->default('08:00')->required(),
        ])->visible(fn () => Perm::can('penjualan', 'buat'))];
    }

    public static function viewActions(): array
    {
        $can = fn () => Perm::can('penjualan', 'ubah');

        return [
            Act::make('urut', 'Urutkan terdekat', 'heroicon-m-arrows-up-down', fn (DeliveryRoute $record) => RouteService::optimize($record), null, 'primary')->visible(fn (DeliveryRoute $record) => $can() && $record->status === 'draft'),
            Act::make('berangkat', 'Berangkat', 'heroicon-m-truck', fn (DeliveryRoute $record) => RouteService::start($record), 'Rute dimulai. Kirim tautan pengemudi.', 'success')->visible(fn (DeliveryRoute $record) => $can() && $record->status === 'draft'),
            Action::make('sopir')->label('Tautan pengemudi')->icon('heroicon-m-device-phone-mobile')->color('gray')->url(fn (DeliveryRoute $record) => route('antar', $record->token))->openUrlInNewTab(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDeliveryRoute::route('/'),
            'create' => Pages\CreateDeliveryRoute::route('/baru'),
            'view' => Pages\ViewDeliveryRoute::route('/{record}'),
            'edit' => Pages\EditDeliveryRoute::route('/{record}/ubah'),
        ];
    }
}
