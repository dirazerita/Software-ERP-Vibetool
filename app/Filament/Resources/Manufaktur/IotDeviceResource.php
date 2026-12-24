<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\IotDevice;
use App\Services\IotService;
use App\Support\Perm;

class IotDeviceResource extends ErpResource
{
    protected static ?string $model = IotDevice::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Alat tersambung';

    public static int $order = 41;

    public static array $names = ['Alat', 'Alat tersambung'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->req()->search(),
            F::text('name', 'Nama')->req()->search(),
            F::select('kind', 'Jenis', IotService::KINDS)->req()->default('mesin')->filter(),
            F::rel('machine_id', 'Mesin', 'machine')->form(),
            F::rel('work_center_id', 'Pusat kerja', 'workCenter')->filter(),
            F::rel('warehouse_id', 'Gudang', 'warehouse')->form()->help('Untuk pembaca RFID: tempat pembaca ini dipasang.'),
            F::rel('location_id', 'Rak', 'location', 'code')->form(),
            F::select('mode', 'Cara kerja RFID', ['gerbang' => 'Gerbang: barang yang lewat dianggap pindah ke gudang ini', 'hitung' => 'Hitung: hanya mencatat yang terbaca'])->form(),
            F::datetime('last_seen_at', 'Terakhir mengirim')->list(),
            F::bool('is_active', 'Aktif')->default(true),
            F::json('limits', 'Batas aman', [F::text('ukuran', 'Ukuran')->req(), F::num('min', 'Paling kecil'), F::num('maks', 'Paling besar'), F::select('tindakan', 'Bila lewat batas', ['beri_tahu' => 'Beri tahu', 'perawatan' => 'Beri tahu dan buat perintah perawatan'])->default('beri_tahu')])->help('Nama ukuran harus sama dengan yang dikirim alat, misalnya suhu atau getaran.'),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function viewActions(): array
    {
        return [Act::make('token_baru', 'Ganti kunci alat', 'heroicon-m-arrow-path', function (IotDevice $record) {
            $record->update(['token' => bin2hex(random_bytes(20))]);
        }, 'Kunci lama tidak berlaku lagi. Pasang kunci baru di alatnya.', 'gray', [], true)->visible(fn () => Perm::can('manufaktur', 'ubah'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIotDevice::route('/'),
            'create' => Pages\CreateIotDevice::route('/baru'),
            'view' => Pages\ViewIotDevice::route('/{record}'),
            'edit' => Pages\EditIotDevice::route('/{record}/ubah'),
        ];
    }
}
