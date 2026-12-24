<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\IotAlert;
use App\Support\Perm;

class IotAlertResource extends ErpResource
{
    protected static ?string $model = IotAlert::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bell-alert';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Alat tersambung';

    public static int $order = 42;

    public static array $names = ['Peringatan alat', 'Peringatan alat'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::datetime('created_at', 'Waktu'),
            F::rel('iot_device_id', 'Alat', 'iotDevice')->filter(),
            F::text('message', 'Peringatan')->search(),
            F::num('value', 'Nilai'),
            F::rel('maintenance_order_id', 'Perawatan', 'maintenanceOrder', 'number'),
            F::status(['baru' => 'Baru', 'ditangani' => 'Ditangani']),
        ];
    }

    public static function rowActions(): array
    {
        return [Act::make('tangani', 'Sudah ditangani', 'heroicon-m-check', fn (IotAlert $record) => $record->update(['status' => 'ditangani', 'handled_at' => now(), 'user_id' => auth()->id()]), 'Peringatan ditutup.', 'success')->visible(fn (IotAlert $record) => $record->status === 'baru' && Perm::can('manufaktur', 'ubah'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageIotAlert::route('/'),
        ];
    }
}
