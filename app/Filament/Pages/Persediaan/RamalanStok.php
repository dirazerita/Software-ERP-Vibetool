<?php

namespace App\Filament\Pages\Persediaan;

use App\Erp\ReportPage;
use App\Services\StockReports;

class RamalanStok extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $slug = 'ramalan-stok';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 73;

    public static string $label = 'Ramalan permintaan';

    protected array $uses = [];

    protected string $note = 'Memakai tren 24 bulan terakhir dan pola musiman bila datanya sudah setahun.';

    public function tables(): array
    {
        return StockReports::forecast();
    }
}
