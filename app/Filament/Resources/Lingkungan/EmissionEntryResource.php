<?php

namespace App\Filament\Resources\Lingkungan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\EmissionEntry;
use App\Services\CarbonService;
use App\Support\Perm;

class EmissionEntryResource extends ErpResource
{
    protected static ?string $model = EmissionEntry::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cloud';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Emisi karbon';

    public static int $order = 10;

    public static array $names = ['Catatan emisi', 'Catatan emisi'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::rel('emission_factor_id', 'Sumber emisi', 'emissionFactor', 'name', fn ($q) => $q->where('is_active', true))->req()->filter(),
            F::num('qty', 'Jumlah')->req()->help('Dalam satuan faktornya, misalnya liter, kWh, atau kg.'),
            F::select('scope', 'Cakupan', CarbonService::SCOPES)->list()->filter(),
            F::num('co2e', 'kg CO2e')->list()->total(),
            F::rel('branch_id', 'Cabang', 'branch')->filter(),
            F::text('description', 'Keterangan')->search(),
        ];
    }

    public static function saving(array $data): array
    {
        return CarbonService::fill($data);
    }

    public static function headerActions(): array
    {
        return [Act::make('tarik', 'Tarik dari catatan BBM', 'heroicon-m-arrow-path', fn () => CarbonService::collect().' catatan baru.', null, 'primary')->visible(fn () => Perm::can('lingkungan', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEmissionEntry::route('/'),
        ];
    }
}
