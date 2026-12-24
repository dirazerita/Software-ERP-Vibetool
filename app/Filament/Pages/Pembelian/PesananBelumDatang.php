<?php

namespace App\Filament\Pages\Pembelian;

use App\Erp\ReportPage;
use App\Services\TradeReports;

class PesananBelumDatang extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $slug = 'pesanan-belum-datang';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 72;

    public static string $label = 'Pesanan belum datang';

    protected array $uses = [];

    public function tables(): array
    {
        return [TradeReports::backorders('pesanan_beli')];
    }
}
