<?php

namespace App\Filament\Pages\Pembelian;

use App\Erp\ReportPage;
use App\Services\TradeReports;

class LaporanPembelian extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $slug = 'laporan-pembelian';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 70;

    public static string $label = 'Laporan pembelian';

    protected array $uses = ['tanggal', 'pilihan'];

    public function choices(): array
    {
        return TradeReports::GROUPS_PURCHASE;
    }

    public function tables(): array
    {
        return [TradeReports::purchases($this->dari, $this->sampai, $this->pilihan ?: 'pemasok')];
    }
}
