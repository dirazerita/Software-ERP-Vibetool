<?php

namespace App\Filament\Pages\Sdm;

use App\Erp\ReportPage;
use App\Models\Attendance;
use App\Models\Employee;
use App\Services\HrService;

class RekapAbsensi extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $slug = 'rekap-absensi';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 70;

    public static string $label = 'Rekap absensi';

    public function tables(): array
    {
        $rows = Attendance::whereBetween('date', [$this->dari, $this->sampai])->get()->groupBy('employee_id');
        $out = Employee::with('department')->where('status', 'aktif')->orderBy('name')->get()->map(function ($e) use ($rows) {
            $r = $rows[$e->id] ?? collect();
            $n = fn (string $s) => $r->where('status', $s)->count() ?: '';

            return static::row([$e->name, $e->department?->name, $n('hadir'), $n('terlambat'), $n('cuti'), $n('sakit'), $n('dinas'), $n('alpa'), $r->sum('late_minutes'), round($r->sum('worked_minutes') / 60, 1), HrService::leaveBalance($e)]);
        })->all();

        return [['judul' => 'Rekap absensi', 'kolom' => ['Karyawan', 'Departemen', 'Hadir', 'Terlambat', 'Cuti', 'Sakit', 'Dinas', 'Alpa', 'Menit telat', 'Jam kerja', 'Sisa cuti'], 'kanan' => [false, false, true, true, true, true, true, true, true, true, true], 'baris' => $out]];
    }
}
