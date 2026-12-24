<?php

namespace App\Filament\Resources\Penggajian;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\PayrollComponent;

class PayrollComponentResource extends ErpResource
{
    protected static ?string $model = PayrollComponent::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-vertical';

    public static ?string $module = 'penggajian';

    public static ?string $cluster_ = 'Pengaturan gaji';

    public static int $order = 21;

    public static array $names = ['Komponen gaji', 'Komponen gaji'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::select('kind', 'Jenis', ['tunjangan' => 'Tunjangan', 'potongan' => 'Potongan'])->req()->default('tunjangan'),
            F::money('amount', 'Jumlah tetap')->default(0),
            F::pct('percent', 'Persen gaji pokok')->default(0),
            F::bool('taxable', 'Kena pajak')->default(true),
            F::bool('for_all', 'Untuk semua karyawan')->default(true),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePayrollComponent::route('/'),
        ];
    }
}
