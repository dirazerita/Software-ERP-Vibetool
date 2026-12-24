<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Erp\Pick;
use App\Models\ExpenseClaim;
use App\Services\ApprovalService;
use App\Services\HrService;
use App\Support\Perm;
use Filament\Forms\Components\DatePicker;
use Illuminate\Database\Eloquent\Model;

class ExpenseClaimResource extends ErpResource
{
    protected static ?string $model = ExpenseClaim::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-receipt-refund';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Klaim';

    public static int $order = 30;

    public static array $names = ['Klaim biaya', 'Klaim biaya'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::rel('employee_id', 'Karyawan', 'employee')->req()->filter()->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::text('description', 'Keperluan')->req()->search(),
            F::rel('project_id', 'Proyek', 'project')->form(),
            F::file('receipt', 'Bukti (foto/PDF)'),
            F::money('total', 'Total')->list()->total(),
            F::status(['menunggu' => 'Menunggu', 'disetujui' => 'Disetujui', 'dibayar' => 'Dibayar', 'ditolak' => 'Ditolak']),
            F::lines('lines', 'Rincian', [
                F::rel('account_id', 'Jenis biaya', 'account', 'name', fn ($q) => $q->where('type', 'beban')->where('is_group', false))->req(),
                F::text('description', 'Keterangan')->req(),
                F::money('amount', 'Jumlah')->req()->span(180),
            ])->req(),
        ];
    }

    public static function saved(Model $record): void
    {
        $record->update(['total' => $record->lines()->sum('amount')]);
        $record->status === 'menunggu' && ApprovalService::request($record, 'klaim', (float) $record->total);
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'menunggu';
    }

    public static function viewActions(): array
    {
        $open = fn (ExpenseClaim $record) => $record->status === 'menunggu' && ! ApprovalService::pending($record) && Perm::can('sdm', 'setujui');

        return [
            Act::make('setuju', 'Setujui', 'heroicon-m-check', fn (ExpenseClaim $record) => HrService::approveClaim($record), 'Klaim disetujui dan dijurnal.', 'success', [], true)->visible($open),
            Act::make('tolak', 'Tolak', 'heroicon-m-x-mark', fn (ExpenseClaim $record) => $record->update(['status' => 'ditolak', 'approved_by' => auth()->id()]) ? 'Klaim ditolak.' : null, null, 'danger', [], true)->visible($open),
            Act::make('bayar', 'Bayar', 'heroicon-m-banknotes', fn (ExpenseClaim $record, array $data) => HrService::payClaim($record, (int) $data['account_id'], $data['tanggal']), 'Klaim dibayar.', 'primary', [Pick::cash(), DatePicker::make('tanggal')->label('Tanggal')->default(now())->required()])->visible(fn (ExpenseClaim $record) => $record->status === 'disetujui' && Perm::can('akuntansi', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExpenseClaim::route('/'),
            'create' => Pages\CreateExpenseClaim::route('/baru'),
            'view' => Pages\ViewExpenseClaim::route('/{record}'),
            'edit' => Pages\EditExpenseClaim::route('/{record}/ubah'),
        ];
    }
}
