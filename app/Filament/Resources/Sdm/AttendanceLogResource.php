<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\AttendanceLog;
use App\Services\DeviceService;
use App\Support\Perm;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Facades\Storage;

class AttendanceLogResource extends ErpResource
{
    protected static ?string $model = AttendanceLog::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Waktu kerja';

    public static int $order = 28;

    public static array $names = ['Catatan mesin', 'Catatan mesin'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::datetime('at', 'Waktu')->filter(),
            F::text('pin', 'Nomor di mesin')->search(),
            F::rel('employee_id', 'Karyawan', 'employee')->filter(),
            F::text('direction', 'Tombol'),
            F::text('verify', 'Cara'),
            F::rel('attendance_device_id', 'Mesin', 'device')->filter(),
            F::status(['dipakai' => 'Masuk absensi', 'asing' => 'Belum dikenal', 'dicatat' => 'Dicatat'], ['dipakai' => 'success', 'asing' => 'warning']),
            F::text('note', 'Keterangan')->more(),
        ];
    }

    public static function headerActions(): array
    {
        return [
            Act::make('berkas', 'Unggah attlog.dat', 'heroicon-m-arrow-up-tray', function (array $data) {
                $r = DeviceService::store((string) Storage::disk('local')->get($data['berkas']), null, true);
                Storage::disk('local')->delete($data['berkas']);

                return "{$r['baru']} catatan baru dari {$r['dibaca']} baris, {$r['asing']} belum dikenal.";
            }, null, 'primary', [FileUpload::make('berkas')->label('Berkas dari USB mesin')->disk('local')->directory('impor')->required()->maxSize(20480)->helperText('Untuk mesin yang tidak tersambung internet.')])->visible(fn () => Perm::can('sdm', 'proses')),
            Act::make('ulang', 'Cocokkan lagi', 'heroicon-m-arrow-path', fn () => DeviceService::retry().' catatan masuk absensi.')->visible(fn () => Perm::can('sdm', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAttendanceLog::route('/')];
    }
}
