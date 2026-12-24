<?php

namespace App\Services;

use App\Models\AttendanceDevice;
use App\Models\AttendanceLog;
use App\Models\Employee;
use Carbon\Carbon;
use Throwable;

/** Mengubah catatan mesin absensi menjadi absensi harian. */
class DeviceService
{
    protected const DIRECTIONS = ['0' => 'Masuk', '1' => 'Pulang', '2' => 'Istirahat', '3' => 'Selesai istirahat', '4' => 'Lembur masuk', '5' => 'Lembur pulang'];

    protected const WAYS = ['0' => 'Sandi', '1' => 'Sidik jari', '4' => 'Kartu', '15' => 'Wajah', '25' => 'Telapak'];

    /**
     * Baris dipisah tab: nomor pengguna, waktu, lalu status dan cara. Berkas attlog.dat dari USB punya satu kolom tambahan (nomor mesin) sebelum status.
     *
     * @return array{dibaca: int, baru: int, asing: int}
     */
    public static function store(string $text, ?AttendanceDevice $device = null, bool $usb = false): array
    {
        $read = $new = $unknown = 0;
        $shift = $usb ? 1 : 0;
        $offset = $device->utc_offset ?? (int) round(now()->offsetHours);
        foreach (array_slice(preg_split('/\R/', $text), 0, 100000) as $line) {
            $c = explode("\t", trim($line, "\r\n"));
            $pin = trim($c[0]);
            if ($pin === '' || strlen($pin) > 50 || ! preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d(:\d\d)?$/', trim($c[1] ?? ''))) {
                continue;
            }
            $read++;
            try {
                $at = Carbon::parse(trim($c[1]), sprintf('%+03d:00', $offset))->setTimezone(config('app.timezone'));
            } catch (Throwable) {
                continue;
            }
            // Mesin yang jamnya rusak tidak boleh mengisi absensi masa depan.
            if ($at->year < 2015 || $at > now()->addDay()) {
                continue;
            }
            $log = AttendanceLog::firstOrCreate(['pin' => $pin, 'at' => $at], [
                'attendance_device_id' => $device?->id, 'direction' => self::DIRECTIONS[trim($c[2 + $shift] ?? '')] ?? null, 'verify' => self::WAYS[trim($c[3 + $shift] ?? '')] ?? null,
            ]);
            if ($log->wasRecentlyCreated) {
                $new++;
                $unknown += static::apply($log) ? 0 : 1;
            }
        }

        return ['dibaca' => $read, 'baru' => $new, 'asing' => $unknown];
    }

    public static function apply(AttendanceLog $log): bool
    {
        $e = Employee::with('shift')->where('status', 'aktif')->where('device_pin', $log->pin)->first() ?? Employee::with('shift')->where('status', 'aktif')->where('code', $log->pin)->first();
        if (! $e) {
            $log->update(['status' => 'asing', 'note' => 'Nomor ini belum dihubungkan ke karyawan']);

            return false;
        }
        HrService::punch($e, $log->at);
        $log->update(['employee_id' => $e->id, 'status' => 'dipakai', 'note' => null]);

        return true;
    }

    /** Dijalankan setelah nomor mesin karyawan dilengkapi. */
    public static function retry(): int
    {
        return AttendanceLog::where('status', 'asing')->orderBy('at')->limit(20000)->get()->filter(fn ($l) => static::apply($l))->count();
    }
}
