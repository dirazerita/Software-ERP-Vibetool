<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\SalesTarget;
use App\Services\CommissionService;

class SalesTargetResource extends ErpResource
{
    protected static ?string $model = SalesTarget::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Tim sales';

    public static int $order = 50;

    public static array $names = ['Target sales', 'Target & komisi'];

    public static function fields(): array
    {
        return [
            F::text('period', 'Bulan (tttt-bb)')->req()->default(fn () => now()->format('Y-m'))->search()->tune(fn ($c) => $c->regex('/^\d{4}-(0[1-9]|1[0-2])$/')),
            F::rel('employee_id', 'Sales', 'employee', 'name', fn ($q) => $q->where('is_sales', true))->req()->filter(),
            F::money('target', 'Target')->req()->total(),
            F::pct('commission_pct', 'Komisi')->default(1),
            F::money('bonus', 'Bonus bila tercapai')->default(0),
            F::money('capaian', 'Capaian')->list()->column(fn ($c) => $c->state(fn (SalesTarget $record) => CommissionService::row($record->employee_id, $record->period)['capaian'])->sortable(false)),
            F::pct('persen', 'Persen')->list()->column(fn ($c) => $c->state(fn (SalesTarget $record) => CommissionService::row($record->employee_id, $record->period)['persen'])->sortable(false)),
            F::money('komisi', 'Komisi didapat')->list()->column(fn ($c) => $c->state(fn (SalesTarget $record) => CommissionService::row($record->employee_id, $record->period)['komisi'])->sortable(false)),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSalesTarget::route('/'),
        ];
    }
}
