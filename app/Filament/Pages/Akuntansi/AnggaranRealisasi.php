<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Models\Budget;
use App\Services\BudgetService;

class AnggaranRealisasi extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-pie';

    protected static ?string $slug = 'anggaran-realisasi';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Laporan keuangan';

    public static int $order = 79;

    public static string $label = 'Anggaran vs realisasi';

    protected array $uses = ['sampai'];

    public function tables(): array
    {
        $year = (int) substr($this->sampai, 0, 4);
        $month = (int) substr($this->sampai, 5, 2);
        $out = [];
        foreach (Budget::with('account', 'costCenter', 'project')->where('year', $year)->get() as $b) {
            $plan = $b->months ? array_sum(array_map('floatval', array_slice(array_values($b->months), 0, $month))) : $b->total * $month / 12;
            $actual = BudgetService::actual($b, $month);
            $out[] = static::row([$b->name, $b->account?->name, $b->costCenter?->name ?? $b->project?->name, $plan, $actual, $plan - $actual, $plan > 0 ? round($actual / $plan * 100, 1) : '', $b->total]);
        }

        return [['judul' => "Anggaran $year sampai bulan $month", 'kolom' => ['Anggaran', 'Akun', 'Pusat biaya/proyek', 'Rencana', 'Realisasi', 'Selisih', '%', 'Setahun'], 'kanan' => [false, false, false, true, true, true, true, true], 'baris' => $out]];
    }
}
