<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Actions\PaymentBatchActions;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\PaymentBatch;

class PaymentBatchResource extends ErpResource
{
    protected static ?string $model = PaymentBatch::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pembayaran massal';

    public static int $order = 30;

    public static array $names = ['Pembayaran massal', 'Pembayaran massal'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search()->list(),
            F::date('date', 'Tanggal bayar')->req()->default(fn () => now())->filter(),
            F::rel('account_id', 'Bayar dari', 'account', 'name', fn ($q) => $q->where('subtype', 'bank'))->req(),
            F::rel('bank_connection_id', 'Kirim lewat', 'bankConnection', 'bank', fn ($q) => $q->where('is_active', true))->help('Kosongkan untuk mengunduh berkasnya dan membayar sendiri lewat internet banking.'),
            F::num('count', 'Tujuan')->list(),
            F::money('total', 'Jumlah')->list()->total(),
            F::rel('user_id', 'Dibuat oleh', 'user')->list(),
            F::rel('approved_by', 'Disetujui oleh', 'approver')->list(),
            F::status(['draft' => 'Draf', 'menunggu' => 'Menunggu persetujuan', 'disetujui' => 'Disetujui', 'dikirim' => 'Sedang dikirim', 'selesai' => 'Selesai', 'sebagian' => 'Sebagian gagal', 'batal' => 'Batal']),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function viewActions(): array
    {
        return PaymentBatchActions::all();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPaymentBatch::route('/'),
            'create' => Pages\CreatePaymentBatch::route('/baru'),
            'view' => Pages\ViewPaymentBatch::route('/{record}'),
        ];
    }
}
