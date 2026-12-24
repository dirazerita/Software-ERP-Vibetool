<?php

namespace App\Filament\Pages\Penjualan;

use App\Erp\ReportPage;
use App\Services\TradeReports;

class LaporanPenjualan extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $slug = 'laporan-penjualan';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 70;

    public static string $label = 'Laporan penjualan';

    protected array $uses = ['tanggal', 'pilihan'];

    public function choices(): array
    {
        return TradeReports::GROUPS_SALES;
    }

    public function tables(): array
    {
        return [TradeReports::sales($this->dari, $this->sampai, $this->pilihan ?: 'bulan')];
    }
}
