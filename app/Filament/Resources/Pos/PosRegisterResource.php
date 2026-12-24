<?php

namespace App\Filament\Resources\Pos;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\PosRegister;

class PosRegisterResource extends ErpResource
{
    protected static ?string $model = PosRegister::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-computer-desktop';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Pengaturan kasir';

    public static int $order = 50;

    public static array $names = ['Mesin kasir', 'Mesin kasir'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req(),
            F::rel('branch_id', 'Cabang', 'branch')->filter(),
            F::rel('warehouse_id', 'Gudang', 'warehouse')->req(),
            F::rel('cash_account_id', 'Akun kas laci', 'cashAccount', 'name', fn ($q) => $q->whereIn('subtype', ['kas']))->req(),
            F::rel('bank_account_id', 'Akun non-tunai', 'bankAccount', 'name', fn ($q) => $q->whereIn('subtype', ['bank']))->req(),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePosRegister::route('/'),
        ];
    }
}
