<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\WorkCenter;

class WorkCenterResource extends ErpResource
{
    protected static ?string $model = WorkCenter::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Rancangan';

    public static int $order = 11;

    public static array $names = ['Pusat kerja', 'Pusat kerja'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->req(),
            F::text('name', 'Nama')->req()->search(),
            F::num('hours_per_day', 'Jam per hari')->default(8)->req(),
            F::text('shift_start', 'Jam mulai')->default('08:00')->req()->form()->tune(fn ($f) => $f->type('time')),
            F::num('slots', 'Jumlah mesin')->default(1)->req()->help('Berapa pekerjaan yang bisa berjalan bersamaan.'),
            F::money('cost_per_hour', 'Upah per jam')->default(0),
            F::money('overhead_per_hour', 'Overhead per jam')->default(0),
            F::pct('efficiency', 'Efisiensi')->default(100),
            F::num('kwh_per_hour', 'Listrik per jam (kWh)')->default(0)->form(),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageWorkCenter::route('/'),
        ];
    }
}
