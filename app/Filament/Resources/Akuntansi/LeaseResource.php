<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Lease;

class LeaseResource extends ErpResource
{
    protected static ?string $model = Lease::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Standar akuntansi';

    public static int $order = 62;

    public static array $names = ['Sewa jangka panjang', 'Sewa jangka panjang'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Yang disewa')->req()->search(),
            F::rel('partner_id', 'Pemilik', 'partner')->search(),
            F::date('starts_at', 'Mulai')->req(),
            F::num('months', 'Lama (bulan)')->req(),
            F::money('payment', 'Sewa per bulan')->req(),
            F::pct('rate', 'Bunga pinjaman per tahun')->default(10)->req()->help('Suku bunga bila aset ini dibeli dengan pinjaman bank.'),
            F::money('initial_cost', 'Biaya awal')->default(0)->more(),
            F::rel('expense_account_id', 'Akun beban sewa di buku utama', 'expenseAccount', 'name', fn ($q) => $q->where('type', 'beban')->where('is_group', false))->more()->help('Kosongkan untuk Beban sewa.'),
            F::date('ended_at', 'Berakhir lebih awal')->more(),
            F::status(['aktif' => 'Aktif', 'selesai' => 'Selesai']),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLease::route('/'),
            'create' => Pages\CreateLease::route('/baru'),
            'view' => Pages\ViewLease::route('/{record}'),
            'edit' => Pages\EditLease::route('/{record}/ubah'),
        ];
    }
}
