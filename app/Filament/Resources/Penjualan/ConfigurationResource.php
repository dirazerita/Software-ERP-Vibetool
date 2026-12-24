<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Configuration;
use App\Services\ConfiguratorService;
use App\Support\Perm;

class ConfigurationResource extends ErpResource
{
    protected static ?string $model = Configuration::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Konfigurator';

    public static int $order = 52;

    public static array $names = ['Hasil konfigurasi', 'Hasil konfigurasi'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search(),
            F::rel('configurator_id', 'Barang', 'configurator')->filter(),
            F::rel('partner_id', 'Pelanggan', 'partner')->filter()->search(),
            F::area('summary', 'Pilihan'),
            F::num('qty', 'Jumlah'),
            F::money('price', 'Harga/unit'),
            F::money('cost', 'Biaya/unit'),
            F::rel('document_id', 'Penawaran', 'document', 'number'),
            F::rel('product_id', 'Produk khusus', 'product')->more(),
            F::rel('bom_id', 'BOM', 'bom', 'code')->more(),
            F::rel('production_order_id', 'Perintah produksi', 'productionOrder', 'number'),
            F::json('materials', 'Bahan', [F::text('nama', 'Bahan'), F::num('qty', 'Jumlah'), F::money('biaya', 'Biaya')]),
            F::json('steps', 'Proses', [F::text('nama', 'Proses'), F::text('pusat', 'Pusat kerja'), F::num('menit', 'Menit')]),
        ];
    }

    public static function viewActions(): array
    {
        return [
            Act::make('buat', 'Buat perintah produksi', 'heroicon-m-cog-8-tooth', fn (Configuration $record) => ConfiguratorService::produce($record), null, 'primary', [], 'Produk khusus dan BOM dibuat dari hasil ini, lalu perintah produksinya direncanakan.')->visible(fn (Configuration $record) => ! $record->production_order_id && Perm::can('manufaktur', 'buat')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConfiguration::route('/'),
            'view' => Pages\ViewConfiguration::route('/{record}'),
        ];
    }
}
