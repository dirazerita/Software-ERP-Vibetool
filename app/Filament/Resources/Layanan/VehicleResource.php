<?php

namespace App\Filament\Resources\Layanan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Vehicle;

class VehicleResource extends ErpResource
{
    protected static ?string $model = Vehicle::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    public static ?string $module = 'layanan';

    public static ?string $cluster_ = 'Armada';

    public static int $order = 30;

    public static array $names = ['Kendaraan', 'Kendaraan'];

    public static function fields(): array
    {
        return [
            F::text('plate', 'Nomor polisi')->req()->search(),
            F::text('name', 'Nama')->req()->search(),
            F::text('kind', 'Jenis'),
            F::rel('employee_id', 'Pengemudi', 'employee'),
            F::num('year', 'Tahun')->column(fn ($c) => $c->formatStateUsing(fn ($state) => $state)),
            F::num('odometer', 'Kilometer')->default(0),
            F::num('capacity', 'Muatan (kg)')->help('Dipakai saat menyusun rute kirim.'),
            F::rel('emission_factor_id', 'Bahan bakar', 'emissionFactor', 'name', fn ($q) => $q->where('category', 'bergerak'))->form()->help('Dipakai menghitung emisi dari catatan BBM.'),
            F::date('tax_due', 'Pajak (STNK)')->column(fn ($c) => $c->color(fn ($record) => $record->tax_due && $record->tax_due < now()->addDays(30) ? 'danger' : null)),
            F::date('kir_due', 'KIR')->column(fn ($c) => $c->color(fn ($record) => $record->kir_due && $record->kir_due < now()->addDays(30) ? 'danger' : null)),
            F::date('insurance_due', 'Asuransi'),
            F::rel('asset_id', 'Aset', 'asset')->form(),
            F::select('status', 'Status', ['aktif' => 'Aktif', 'servis' => 'Diservis', 'nonaktif' => 'Tidak dipakai'])->default('aktif')->filter(),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageVehicle::route('/'),
        ];
    }
}
