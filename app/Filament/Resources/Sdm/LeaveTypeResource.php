<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\LeaveType;

class LeaveTypeResource extends ErpResource
{
    protected static ?string $model = LeaveType::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-list-bullet';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Waktu kerja';

    public static int $order = 24;

    public static array $names = ['Jenis cuti', 'Jenis cuti'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req(),
            F::bool('deduct_quota', 'Memotong jatah')->default(true),
            F::bool('is_paid', 'Tetap digaji')->default(true),
            F::num('max_days', 'Paling lama (hari)'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageLeaveType::route('/'),
        ];
    }
}
