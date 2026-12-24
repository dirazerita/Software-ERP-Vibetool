<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Budget;
use App\Services\BudgetService;

class BudgetResource extends ErpResource
{
    protected static ?string $model = Budget::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-pie';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Perencanaan';

    public static int $order = 40;

    public static array $names = ['Anggaran', 'Anggaran'];

    public static function fields(): array
    {
        return [
            F::num('year', 'Tahun')->req()->default(fn () => now()->year)->column(fn ($c) => $c->formatStateUsing(fn ($state) => $state)),
            F::text('name', 'Nama')->req()->search(),
            F::rel('account_id', 'Akun', 'account', 'name', fn ($q) => $q->whereIn('type', ['beban', 'pendapatan'])->where('is_group', false))->req()->filter(),
            F::rel('cost_center_id', 'Pusat biaya', 'costCenter')->filter(),
            F::rel('project_id', 'Proyek', 'project')->filter(),
            F::money('total', 'Anggaran setahun')->req()->total(),
            F::bool('block_over', 'Tahan pembelian yang melebihi')->form(),
            F::money('realisasi', 'Realisasi')->list()->column(fn ($c) => $c->state(fn (Budget $record) => BudgetService::actual($record))->sortable(false)),
            F::pct('terpakai', 'Terpakai')->list()->column(fn ($c) => $c->state(fn (Budget $record) => $record->total > 0 ? BudgetService::actual($record) / $record->total * 100 : null)->sortable(false)->color(fn ($state) => $state > 100 ? 'danger' : ($state > 80 ? 'warning' : null))),
            F::kv('months', 'Rincian per bulan (opsional)'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBudget::route('/'),
            'create' => Pages\CreateBudget::route('/baru'),
            'edit' => Pages\EditBudget::route('/{record}/ubah'),
        ];
    }
}
