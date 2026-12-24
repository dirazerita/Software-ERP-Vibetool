<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\AttendanceDevice;

class AttendanceDeviceResource extends ErpResource
{
    protected static ?string $model = AttendanceDevice::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-finger-print';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Waktu kerja';

    public static int $order = 27;

    public static array $names = ['Mesin absensi', 'Mesin absensi'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::text('serial', 'Nomor seri')->req()->search()->help('Di mesin, buka Komunikasi > Cloud Server/ADMS, lalu isi alamat server ini: '.parse_url(config('app.url'), PHP_URL_HOST))->tune(fn ($c) => $c->unique(ignoreRecord: true)),
            F::rel('branch_id', 'Cabang', 'branch')->filter(),
            F::select('utc_offset', 'Zona waktu mesin', [7 => 'WIB', 8 => 'WITA', 9 => 'WIT'])->default(7),
            F::bool('is_active', 'Aktif')->default(true),
            F::datetime('last_seen_at', 'Terakhir terhubung')->list(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAttendanceDevice::route('/')];
    }
}
