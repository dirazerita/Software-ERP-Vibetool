<?php

namespace App\Filament\Pages\Persediaan;

use App\Erp\ReportPage;
use App\Models\Warehouse;
use App\Services\StockReports;

class StokGudang extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?string $slug = 'stok-gudang';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 70;

    public static string $label = 'Stok & nilai persediaan';

    protected array $uses = ['pilihan'];

    public function choiceLabel(): string
    {
        return 'Gudang';
    }

    public function choices(): array
    {
        return ['' => 'Semua gudang'] + Warehouse::orderBy('name')->pluck('name', 'id')->all();
    }

    public function tables(): array
    {
        return [StockReports::onHand((int) $this->pilihan ?: null)];
    }
}
