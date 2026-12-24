<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Machine;

class MachineResource extends ErpResource
{
    protected static ?string $model = Machine::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-server';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Mutu dan mesin';

    public static int $order = 42;

    public static array $names = ['Mesin', 'Mesin'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->list()->search(),
            F::text('name', 'Nama')->req()->search(),
            F::rel('work_center_id', 'Pusat kerja', 'workCenter')->filter(),
            F::rel('asset_id', 'Aset', 'asset')->form(),
            F::num('interval_days', 'Perawatan tiap (hari)')->default(90)->req(),
            F::date('last_service_at', 'Terakhir dirawat'),
            F::date('next_service_at', 'Perawatan berikutnya')->default(fn () => now()->addDays(90))->column(fn ($c) => $c->color(fn (Machine $record) => $record->next_service_at && $record->next_service_at < now() ? 'danger' : null)),
            F::select('status', 'Status', ['aktif' => 'Aktif', 'rusak' => 'Rusak', 'nonaktif' => 'Tidak dipakai'])->default('aktif')->filter(),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMachine::route('/'),
        ];
    }
}
