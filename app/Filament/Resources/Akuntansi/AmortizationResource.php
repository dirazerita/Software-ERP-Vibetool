<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Amortization;
use App\Services\AccountingService;
use App\Support\Perm;
use Illuminate\Database\Eloquent\Model;

class AmortizationResource extends ErpResource
{
    protected static ?string $model = Amortization::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-hourglass';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Aset';

    public static int $order = 42;

    public static array $names = ['Amortisasi', 'Biaya dibayar di muka'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::money('total', 'Nilai')->req(),
            F::num('months', 'Selama (bulan)')->req()->default(12),
            F::date('start_date', 'Mulai')->req()->default(fn () => now()->startOfMonth()),
            F::rel('balance_account_id', 'Akun di neraca', 'balanceAccount', 'name', fn ($q) => $q->whereIn('type', ['aset', 'kewajiban'])->where('is_group', false))->req(),
            F::rel('expense_account_id', 'Akun beban', 'expenseAccount', 'name', fn ($q) => $q->whereIn('type', ['beban', 'pendapatan'])->where('is_group', false))->req(),
            F::num('posted_months', 'Sudah berjalan')->list(),
            F::status(['aktif' => 'Aktif', 'selesai' => 'Selesai']),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->posted_months > 0;
    }

    public static function headerActions(): array
    {
        return [Act::make('jalankan', 'Posting sampai bulan ini', 'heroicon-m-play', fn () => AccountingService::amortize(now()->format('Y-m')).' jurnal amortisasi dibuat.')->visible(fn () => Perm::can('akuntansi', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAmortization::route('/'),
        ];
    }
}
