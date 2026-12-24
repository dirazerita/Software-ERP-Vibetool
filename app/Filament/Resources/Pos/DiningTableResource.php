<?php

namespace App\Filament\Resources\Pos;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\DiningTable;
use App\Support\Tenant;
use Filament\Actions\Action;

class DiningTableResource extends ErpResource
{
    protected static ?string $model = DiningTable::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Restoran';

    public static int $order = 45;

    public static array $names = ['Meja', 'Meja'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Nomor meja')->req()->search(),
            F::text('area', 'Area')->help('Misalnya Dalam, Teras, atau Lantai 2.')->filter(),
            F::num('seats', 'Kursi')->default(4),
            F::rel('pos_register_id', 'Mesin kasir', 'posRegister')->help('Kosongkan bila semua kasir melayani meja ini.'),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function rowActions(): array
    {
        return [Action::make('qr')->label('QR')->icon('heroicon-m-qr-code')->color('gray')->url(fn (DiningTable $record) => route('cetak.meja', $record))->openUrlInNewTab()];
    }

    public static function headerActions(): array
    {
        return [Action::make('semua')->label('Cetak semua QR')->icon('heroicon-m-printer')->color('gray')->url(fn () => route('cetak.meja', ['perusahaan' => Tenant::require()->slug]))->openUrlInNewTab()];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageDiningTable::route('/'),
        ];
    }
}
