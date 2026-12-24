<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Erp\Pick;
use App\Models\MaintenanceOrder;
use App\Services\ProductionService;
use App\Support\Perm;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

class MaintenanceOrderResource extends ErpResource
{
    protected static ?string $model = MaintenanceOrder::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wrench';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Mutu dan mesin';

    public static int $order = 43;

    public static array $names = ['Perawatan', 'Perawatan'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::rel('machine_id', 'Mesin', 'machine')->filter(),
            F::rel('vehicle_id', 'Kendaraan', 'vehicle', 'plate')->form(),
            F::select('kind', 'Jenis', ['preventif' => 'Preventif', 'perbaikan' => 'Perbaikan'])->req()->default('perbaikan')->filter(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::rel('employee_id', 'Teknisi', 'employee'),
            F::area('description', 'Keterangan'),
            F::money('cost', 'Biaya')->list()->total(),
            F::num('downtime_minutes', 'Mesin berhenti (menit)')->list(),
            F::status(['dijadwalkan' => 'Dijadwalkan', 'dikerjakan' => 'Dikerjakan', 'selesai' => 'Selesai']),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status === 'selesai';
    }

    public static function headerActions(): array
    {
        return [Act::make('jadwal', 'Jadwalkan yang jatuh tempo', 'heroicon-m-calendar', fn () => ProductionService::planMaintenance().' perawatan dijadwalkan.')->visible(fn () => Perm::can('manufaktur', 'buat'))];
    }

    public static function rowActions(): array
    {
        return [Act::make('selesai', 'Selesai', 'heroicon-m-check', fn (MaintenanceOrder $record, array $data) => ProductionService::finishMaintenance($record, (float) $data['biaya'], (int) $data['henti'], $data['account_id'] ?? null), 'Perawatan selesai.', 'success', [
            TextInput::make('biaya')->label('Biaya')->numeric()->prefix('Rp')->default(0)->required(),
            Pick::cash(),
            TextInput::make('henti')->label('Mesin berhenti (menit)')->integer()->default(0)->required(),
        ])->visible(fn (MaintenanceOrder $record) => $record->status !== 'selesai' && Perm::can('manufaktur', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMaintenanceOrder::route('/'),
        ];
    }
}
