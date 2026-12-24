<?php

namespace App\Filament\Pages\Persediaan;

use App\Erp\ReportPage;
use App\Services\StockReports;

class UmurStok extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $slug = 'umur-stok';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 72;

    public static string $label = 'Umur & perputaran stok';

    protected array $uses = [];

    protected string $note = 'Stok mati: tidak ada barang keluar selama 90 hari.';

    public function tables(): array
    {
        return [StockReports::aging()];
    }
}
