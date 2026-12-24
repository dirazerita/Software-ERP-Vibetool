<?php

namespace App\Filament\Resources\Pos;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\TableBooking;
use App\Services\RestaurantService;
use App\Support\Perm;

class TableBookingResource extends ErpResource
{
    protected static ?string $model = TableBooking::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Restoran';

    public static int $order = 43;

    public static array $names = ['Reservasi meja', 'Reservasi meja'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama tamu')->req()->search(),
            F::text('phone', 'Telepon')->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::time('time', 'Jam')->req(),
            F::num('guests', 'Tamu')->default(2),
            F::rel('dining_table_id', 'Meja', 'diningTable', 'code', fn ($q) => $q->where('is_active', true)),
            F::select('status', 'Status', ['dipesan' => 'Dipesan', 'datang' => 'Sudah datang', 'batal' => 'Batal'])->default('dipesan')->filter(),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function saving(array $data): array
    {
        return RestaurantService::checkBooking($data);
    }

    public static function rowActions(): array
    {
        return [Act::make('datang', 'Tamu datang', 'heroicon-m-user-plus', fn (TableBooking $record) => RestaurantService::arrive($record), 'Meja dibuka untuk tamu ini.', 'success')->visible(fn (TableBooking $record) => $record->status === 'dipesan' && Perm::can('pos', 'buat'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTableBooking::route('/'),
        ];
    }
}
