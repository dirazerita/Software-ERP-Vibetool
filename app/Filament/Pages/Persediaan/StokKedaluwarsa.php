<?php

namespace App\Filament\Pages\Persediaan;

use App\Erp\ReportPage;
use App\Services\StockReports;

class StokKedaluwarsa extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $slug = 'stok-kedaluwarsa';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 74;

    public static string $label = 'Hampir kedaluwarsa';

    protected array $uses = [];

    public function tables(): array
    {
        return [StockReports::expiring()];
    }
}
