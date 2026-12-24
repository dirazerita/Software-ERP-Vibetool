<?php

namespace App\Filament\Pages\Penjualan;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Services\MarketplaceService;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Illuminate\Support\Facades\Storage;

class ImporMarketplace extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-on-square';

    protected static ?string $slug = 'impor-marketplace';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 42;

    public static string $label = 'Impor marketplace';

    protected static string $need = 'buat';

    protected string $view = 'erp.marketplace';

    public ?array $hasil = null;

    protected function getHeaderActions(): array
    {
        return [Act::make('unggah', 'Unggah pesanan', 'heroicon-m-arrow-up-tray', function (array $data) {
            $this->hasil = MarketplaceService::import(Storage::disk('local')->path($data['berkas']), $data['toko'], (bool) $data['posting']);
            Storage::disk('local')->delete($data['berkas']);

            return "{$this->hasil['berhasil']} pesanan masuk, {$this->hasil['lewat']} dilewati, ".count($this->hasil['gagal']).' gagal.';
        }, null, 'primary', [
            Select::make('toko')->label('Marketplace')->options(MarketplaceService::SHOPS)->required(),
            FileUpload::make('berkas')->label('Berkas pesanan (CSV)')->disk('local')->directory('impor')->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->required(),
            Toggle::make('posting')->label('Langsung konfirmasi pesanannya')->default(true),
        ])];
    }
}
