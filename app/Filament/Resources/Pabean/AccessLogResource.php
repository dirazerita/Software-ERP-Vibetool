<?php

namespace App\Filament\Resources\Pabean;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\AccessLog;

class AccessLogResource extends ErpResource
{
    protected static ?string $model = AccessLog::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    public static ?string $module = 'pabean';

    public static ?string $cluster_ = 'Pengawasan';

    public static int $order = 40;

    public static array $names = ['Catatan akses', 'Catatan akses'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::datetime('at', 'Waktu')->filter(),
            F::rel('user_id', 'Pengguna', 'user')->filter()->search(),
            F::text('page', 'Halaman')->search(),
            F::text('ip', 'Alamat IP'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAccessLog::route('/'),
        ];
    }
}
