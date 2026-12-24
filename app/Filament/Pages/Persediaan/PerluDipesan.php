<?php

namespace App\Filament\Pages\Persediaan;

use App\Erp\Act;
use App\Erp\DocumentResource;
use App\Erp\ReportPage;
use App\Services\StockReports;
use App\Support\Perm;

class PerluDipesan extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $slug = 'perlu-dipesan';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 71;

    public static string $label = 'Perlu dipesan';

    protected array $uses = [];

    protected string $note = 'Stok yang bisa dipakai = stok di gudang - pesanan pelanggan + barang yang akan datang.';

    public function tables(): array
    {
        return [StockReports::reorder()];
    }

    protected function getHeaderActions(): array
    {
        return [
            Act::make('buat_pr', 'Buat permintaan pembelian', 'heroicon-m-shopping-cart', function () {
                $doc = StockReports::makeRequest();

                return redirect(DocumentResource::link($doc));
            }, null, 'primary')->visible(fn () => Perm::can('pembelian', 'buat')),
            ...parent::getHeaderActions(),
        ];
    }
}
