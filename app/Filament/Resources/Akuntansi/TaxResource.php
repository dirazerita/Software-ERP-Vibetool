<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Tax;

class TaxResource extends ErpResource
{
    protected static ?string $model = Tax::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Data master';

    public static int $order = 61;

    public static array $names = ['Pajak', 'Pajak'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->req(),
            F::text('name', 'Nama')->req(),
            F::select('kind', 'Jenis', ['ppn' => 'PPN', 'lain' => 'Lainnya (PB1, dll.)'])->req()->default('ppn'),
            F::pct('rate', 'Tarif')->req(),
            F::num('dpp_factor', 'Faktor DPP')->req()->default(1)->help('PPN 12% barang tidak mewah memakai 0,9166666667 (11/12).')->column(fn ($c) => $c->formatStateUsing(fn ($state) => round($state, 4))),
            F::text('trx_code', 'Kode transaksi Coretax')->help('Contoh 04 untuk DPP nilai lain, 01 untuk DPP penuh.'),
            F::rel('sales_account_id', 'Akun pajak jual', 'salesAccount')->form(),
            F::rel('purchase_account_id', 'Akun pajak beli', 'purchaseAccount')->form(),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTax::route('/'),
        ];
    }
}
