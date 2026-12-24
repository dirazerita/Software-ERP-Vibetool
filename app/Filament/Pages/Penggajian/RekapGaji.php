<?php

namespace App\Filament\Pages\Penggajian;

use App\Erp\ReportPage;
use App\Models\Payslip;

class RekapGaji extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $slug = 'rekap-gaji';

    public static ?string $module = 'penggajian';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 70;

    public static string $label = 'Rekap gaji';

    protected array $uses = ['sampai'];

    protected string $note = 'Menampilkan semua penggajian yang sudah diposting di tahun dari tanggal yang dipilih.';

    public function tables(): array
    {
        $year = substr($this->sampai, 0, 4);
        $slips = Payslip::with('employee')->whereHas('payrollRun', fn ($q) => $q->where('period', 'like', $year.'-%')->where('status', '!=', 'draft'))->get()->groupBy('employee_id');
        $keys = ['gross', 'bpjs_employee', 'pph21', 'loan_deduction', 'net', 'bpjs_employer'];
        $out = $slips->map(fn ($g) => static::row([$g->first()->employee?->name, ...array_map(fn ($k) => $g->sum($k), $keys)]))->sortBy(fn ($r) => $r['sel'][0])->values()->all();
        $out[] = static::row(['Jumlah', ...array_map(fn ($k) => $slips->flatten()->sum($k), $keys)], true);

        return [['judul' => "Rekap $year", 'kolom' => ['Karyawan', 'Bruto', 'BPJS karyawan', 'PPh 21', 'Kasbon', 'Dibayar', 'BPJS perusahaan'], 'kanan' => [false, true, true, true, true, true, true], 'baris' => $out]];
    }
}
