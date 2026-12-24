<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\CashTransaction;
use App\Services\PaymentService;
use App\Support\Perm;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

class CashTransactionResource extends ErpResource
{
    protected static ?string $model = CashTransaction::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wallet';

    protected static ?string $slug = 'kas';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pencatatan';

    public static int $order = 22;

    public static array $names = ['Transaksi kas', 'Kas masuk, keluar, transfer'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::select('type', 'Jenis', ['keluar' => 'Kas keluar', 'masuk' => 'Kas masuk', 'transfer' => 'Transfer antar akun'], ['masuk' => 'success', 'keluar' => 'danger', 'transfer' => 'info'])->req()->default('keluar')->filter()->tune(fn ($c) => $c->live()),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::rel('account_id', 'Akun kas/bank', 'account', 'name', fn ($q) => $q->whereIn('subtype', ['kas', 'bank']))->req()->filter(),
            F::rel('to_account_id', 'Ke akun', 'toAccount', 'name', fn ($q) => $q->whereIn('subtype', ['kas', 'bank']))->tune(fn ($c) => $c->visible(fn (Get $get) => $get('type') === 'transfer')->required(fn (Get $get) => $get('type') === 'transfer')),
            F::money('amount', 'Jumlah')->total()->tune(fn ($c) => $c->visible(fn (Get $get) => $get('type') === 'transfer')->required(fn (Get $get) => $get('type') === 'transfer')),
            F::rel('partner_id', 'Mitra', 'partner')->form(),
            F::text('description', 'Keterangan')->req()->search(),
            F::status(['draft' => 'Draf', 'posted' => 'Diposting', 'batal' => 'Batal']),
            F::lines('lines', 'Rincian', [
                F::rel('account_id', 'Akun', 'account', 'name', fn ($q) => $q->where('is_group', false))->req(),
                F::text('description', 'Keterangan'),
                F::money('amount', 'Jumlah')->req()->span(180),
                F::rel('cost_center_id', 'Pusat biaya', 'costCenter')->span(170),
                F::rel('project_id', 'Proyek', 'project')->span(170),
            ])->tune(fn ($c) => $c->visible(fn (Get $get) => $get('type') !== 'transfer')),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function viewActions(): array
    {
        return static::rowActions();
    }

    public static function rowActions(): array
    {
        return [
            Act::make('posting', 'Posting', 'heroicon-m-check', fn (CashTransaction $record) => PaymentService::postCash($record), 'Transaksi kas diposting.', 'success', [], true)->visible(fn (CashTransaction $record) => $record->status === 'draft' && Perm::can('akuntansi', 'proses')),
            Act::make('batal', 'Batalkan', 'heroicon-m-x-mark', fn (CashTransaction $record) => PaymentService::cancelCash($record), 'Transaksi dibatalkan.', 'danger', [], true)->visible(fn (CashTransaction $record) => $record->status === 'posted' && Perm::can('akuntansi', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCashTransaction::route('/'),
            'create' => Pages\CreateCashTransaction::route('/baru'),
            'view' => Pages\ViewCashTransaction::route('/{record}'),
            'edit' => Pages\EditCashTransaction::route('/{record}/ubah'),
        ];
    }
}
