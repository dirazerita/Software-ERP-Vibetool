<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Erp\Pick;
use App\Models\Document;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\PriceService;
use App\Services\TaxSlipService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;

class PaymentResource extends ErpResource
{
    protected static ?string $model = Payment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pencatatan';

    public static int $order = 21;

    public static array $names = ['Pembayaran', 'Penerimaan & pembayaran'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::select('type', 'Jenis', ['terima' => 'Terima dari pelanggan', 'bayar' => 'Bayar ke pemasok'], ['terima' => 'success', 'bayar' => 'warning'])->req()->default('terima')->filter()->tune(fn ($c) => $c->live()),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::rel('partner_id', 'Pelanggan/pemasok', 'partner')->req()->filter()->search()->tune(fn ($c) => $c->live()),
            F::select('method', 'Cara bayar', PaymentService::METHODS)->req()->default('transfer')->filter()->tune(fn ($c) => $c->live()),
            F::rel('account_id', 'Akun kas/bank', 'account', 'name', fn ($q) => $q->whereIn('subtype', ['kas', 'bank']))->tune(fn ($c) => $c->required(fn (Get $get) => $get('method') !== 'giro')->visible(fn (Get $get) => $get('method') !== 'giro')),
            F::money('amount', 'Jumlah')->req()->help('Nilai yang melunasi tagihan, sebelum potongan PPh dan biaya bank.'),
            F::money('withholding', 'Potongan PPh')->default(0)->form()->tune(fn ($c) => $c->live(onBlur: true)),
            F::text('tax_object_code', 'Kode objek pajak')->form()->tune(fn ($c) => $c->visible(fn (Get $get) => (float) $get('withholding') > 0)->datalist(TaxSlipService::codes())->regex(TaxSlipService::PATTERN)->helperText('Ketik jenisnya untuk mencari, misalnya jasa. Bukti potongnya dibuat otomatis.')),
            F::money('charge', 'Biaya bank')->default(0)->form(),
            F::select('currency', 'Mata uang', [])->opts(fn () => PriceService::currencyOptions())->default('IDR')->form(),
            F::num('rate', 'Kurs')->default(1)->form(),
            F::text('reference', 'Referensi')->search(),
            F::text('giro_number', 'No. giro')->form()->tune(fn ($c) => $c->visible(fn (Get $get) => $get('method') === 'giro')->required(fn (Get $get) => $get('method') === 'giro')),
            F::date('giro_due', 'Jatuh tempo giro')->tune(fn ($c) => $c->visible(fn (Get $get) => $get('method') === 'giro'))->more(),
            F::select('giro_status', 'Giro', ['belum cair' => 'Belum cair', 'cair' => 'Cair', 'ditolak' => 'Ditolak'])->list()->filter(),
            F::status(['draft' => 'Draf', 'menunggu' => 'Menunggu persetujuan', 'ditolak' => 'Ditolak', 'posted' => 'Diposting', 'batal' => 'Batal']),
            F::area('notes', 'Catatan'),
            F::lines('allocations', 'Faktur yang dibayar', [
                F::select('document_id', 'Faktur', [])->req()->opts(fn (Get $get) => Pick::openInvoices($get('../../partner_id'), $get('../../type') === 'bayar' ? 'faktur_beli' : 'faktur_jual'))->tune(fn ($c) => $c->live()->afterStateUpdated(function ($state, Set $set) {
                    $doc = $state ? Document::find($state) : null;
                    $doc && $set('amount', round($doc->total - $doc->paid, 2));
                })),
                F::money('amount', 'Jumlah')->req()->span(200),
            ]),
        ];
    }

    public static function locked(Model $record): bool
    {
        return ! in_array($record->status, ['draft', 'ditolak'], true);
    }

    public static function viewActions(): array
    {
        return static::rowActions();
    }

    public static function rowActions(): array
    {
        $can = fn () => Perm::can('akuntansi', 'proses');

        return [
            Act::make('posting', 'Posting', 'heroicon-m-check', fn (Payment $record) => PaymentService::submit($record)->status === 'menunggu' ? 'Dikirim untuk persetujuan.' : 'Pembayaran diposting.', null, 'success', [], true)->visible(fn (Payment $record) => $can() && in_array($record->status, ['draft', 'ditolak'], true)),
            Act::make('cair', 'Giro cair', 'heroicon-m-banknotes', fn (Payment $record, array $data) => PaymentService::clearGiro($record, (int) $data['account_id'], $data['date']), 'Giro dicatat cair.', 'success', [Pick::cash(), DatePicker::make('date')->label('Tanggal cair')->default(now())->required()])->visible(fn (Payment $record) => $can() && $record->giro_status === 'belum cair' && $record->status === 'posted'),
            Act::make('tolak_giro', 'Giro ditolak', 'heroicon-m-no-symbol', fn (Payment $record) => PaymentService::bounceGiro($record, now()), 'Tagihan dibuka lagi.', 'danger', [], true)->visible(fn (Payment $record) => $can() && $record->giro_status === 'belum cair' && $record->status === 'posted'),
            Act::make('batal', 'Batalkan', 'heroicon-m-x-mark', fn (Payment $record) => PaymentService::cancel($record), 'Pembayaran dibatalkan.', 'danger', [], 'Jurnalnya dibalik dan faktur dibuka lagi.')->visible(fn (Payment $record) => $can() && $record->status === 'posted'),
            Action::make('cetak')->label('Kuitansi')->icon('heroicon-m-printer')->color('gray')->url(fn (Payment $record) => route('cetak.kuitansi', $record))->openUrlInNewTab()->visible(fn (Payment $record) => $record->status === 'posted'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayment::route('/'),
            'create' => Pages\CreatePayment::route('/baru'),
            'view' => Pages\ViewPayment::route('/{record}'),
            'edit' => Pages\EditPayment::route('/{record}/ubah'),
        ];
    }
}
