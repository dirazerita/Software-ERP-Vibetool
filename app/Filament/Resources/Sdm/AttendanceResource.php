<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Attendance;
use Filament\Actions\Action;

class AttendanceResource extends ErpResource
{
    protected static ?string $model = Attendance::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Waktu kerja';

    public static int $order = 20;

    public static array $names = ['Absensi', 'Absensi'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::rel('employee_id', 'Karyawan', 'employee')->req()->filter()->search(),
            F::date('date', 'Tanggal')->req()->filter()->default(fn () => now()),
            F::datetime('check_in', 'Masuk'),
            F::datetime('check_out', 'Pulang'),
            F::select('status', 'Status', ['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'cuti' => 'Cuti', 'sakit' => 'Sakit', 'dinas' => 'Dinas luar', 'alpa' => 'Alpa'])->req()->default('hadir')->filter(),
            F::num('late_minutes', 'Telat (menit)')->default(0),
            F::num('worked_minutes', 'Kerja (menit)')->list(),
            F::num('distance_in', 'Jarak (m)')->list()->more(),
            F::text('flags', 'Perlu dicek')->list()->column(fn ($c) => $c->color('warning')),
            F::text('notes', 'Catatan')->form(),
        ];
    }

    public static function rowActions(): array
    {
        $photo = fn (string $when, string $label) => Action::make('foto_'.$when)->label($label)->icon('heroicon-m-camera')->url(fn (Attendance $record) => route('berkas.absen', [$record->id, $when]))->openUrlInNewTab()
            ->visible(fn (Attendance $record) => (bool) ($when === 'masuk' ? $record->photo_in : $record->photo_out));

        return [$photo('masuk', 'Foto masuk'), $photo('pulang', 'Foto pulang')];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAttendance::route('/'),
        ];
    }
}
