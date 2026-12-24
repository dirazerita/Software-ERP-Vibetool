<?php

namespace App\Filament\Resources\Layanan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\VehicleLog;
use Illuminate\Database\Eloquent\Model;

class VehicleLogResource extends ErpResource
{
    protected static ?string $model = VehicleLog::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map';

    public static ?string $module = 'layanan';

    public static ?string $cluster_ = 'Armada';

    public static int $order = 31;

    public static array $names = ['Catatan armada', 'BBM, servis, perjalanan'];

    public static function fields(): array
    {
        return [
            F::rel('vehicle_id', 'Kendaraan', 'vehicle', 'plate')->req()->filter(),
            F::select('kind', 'Jenis', ['bbm' => 'BBM', 'servis' => 'Servis', 'perjalanan' => 'Perjalanan', 'tol' => 'Tol/parkir', 'lain' => 'Lainnya'])->req()->default('bbm')->filter(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::num('odometer', 'Kilometer'),
            F::num('liters', 'Liter')->total(),
            F::money('cost', 'Biaya')->default(0)->total(),
            F::text('description', 'Keterangan'),
            F::rel('employee_id', 'Pengemudi', 'employee'),
        ];
    }

    public static function saved(Model $record): void
    {
        $v = $record->vehicle;
        $record->odometer > $v->odometer && $v->update(['odometer' => $record->odometer]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageVehicleLog::route('/'),
        ];
    }
}
