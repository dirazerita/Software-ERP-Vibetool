<?php

namespace App\Filament\Resources\Pos;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\PosSession;

class PosSessionResource extends ErpResource
{
    protected static ?string $model = PosSession::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Kasir';

    public static int $order = 20;

    public static array $names = ['Shift kasir', 'Shift kasir'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::rel('pos_register_id', 'Mesin', 'posRegister')->filter(),
            F::rel('user_id', 'Kasir', 'user')->filter(),
            F::datetime('opened_at', 'Buka')->filter(),
            F::datetime('closed_at', 'Tutup'),
            F::money('opening_cash', 'Kas awal'),
            F::money('expected_cash', 'Kas seharusnya'),
            F::money('closing_cash', 'Kas dihitung'),
            F::money('selisih', 'Selisih')->column(fn ($c) => $c->state(fn (PosSession $record) => $record->closed_at ? $record->closing_cash - $record->expected_cash : null)->sortable(false)->color(fn ($state) => $state < 0 ? 'danger' : null)),
            F::status(['buka' => 'Buka', 'tutup' => 'Tutup']),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePosSession::route('/'),
        ];
    }
}
