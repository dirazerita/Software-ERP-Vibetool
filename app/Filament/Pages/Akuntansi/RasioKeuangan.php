<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Services\FinancialReports;
use App\Support\Rp;

class RasioKeuangan extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $slug = 'rasio-keuangan';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Laporan keuangan';

    public static int $order = 77;

    public static string $label = 'Rasio keuangan';

    public function tables(): array
    {
        return [['judul' => 'Rasio keuangan', 'kolom' => ['Rasio', 'Nilai', 'Artinya'], 'kanan' => [false, true, false], 'baris' => array_map(fn ($r) => static::row([$r['nama'], $r['nilai'] === null ? '-' : Rp::n($r['nilai']).' '.$r['format'], $r['arti']]), FinancialReports::ratios($this->dari, $this->sampai))]];
    }
}
