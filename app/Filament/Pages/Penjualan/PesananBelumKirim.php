<?php

namespace App\Filament\Pages\Penjualan;

use App\Erp\ReportPage;
use App\Services\TradeReports;

class PesananBelumKirim extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $slug = 'pesanan-belum-kirim';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 71;

    public static string $label = 'Pesanan belum terkirim';

    protected array $uses = [];

    public function tables(): array
    {
        return [TradeReports::backorders('pesanan_jual')];
    }
}
