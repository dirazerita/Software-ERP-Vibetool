<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\TaxSlip;
use App\Services\Pph21;
use App\Services\TaxSlipService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;

class TaxSlipResource extends ErpResource
{
    protected static ?string $model = TaxSlip::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-minus';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pajak';

    public static int $order = 77;

    public static array $names = ['Bukti potong', 'Bukti potong PPh'];

    public static function fields(): array
    {
        $count = fn (Get $get, Set $set) => $set('amount', round((float) $get('base') * (float) $get('deemed') / 100 * (float) $get('rate') / 100, 2));

        return [
            F::date('date', 'Tanggal potong')->req()->default(fn () => now())->filter(),
            F::select('kind', 'Jenis', ['unifikasi' => 'Dipotong dari pemasok (PPh 23, 4(2), 26)', 'pph21' => 'Dipotong dari perorangan (PPh 21)', 'diterima' => 'Dipotong oleh pelanggan'])->req()->default('unifikasi')->filter()->tune(fn ($c) => $c->live()),
            F::rel('partner_id', 'Mitra', 'partner')->req()->filter(),
            F::text('object_code', 'Kode objek pajak')->req()->tune(fn ($c) => $c->datalist(TaxSlipService::codes())->regex(TaxSlipService::PATTERN)->live(onBlur: true)->afterStateUpdated(function ($state, Get $get, Set $set) use ($count) {
                if ($known = config('erp.pph')[$state] ?? null) {
                    $set('rate', $known[1]);
                    $set('deemed', $known[2] ?? 100);
                    $count($get, $set);
                }
            }))->help('Cocokkan kode dan tarifnya dengan daftar di Coretax.'),
            F::money('base', 'Dasar pengenaan')->req()->tune(fn ($c) => $c->live(onBlur: true)->afterStateUpdated($count)),
            F::pct('deemed', 'Bagian yang kena pajak')->default(100)->form()->tune(fn ($c) => $c->live(onBlur: true)->afterStateUpdated($count)->visible(fn (Get $get) => $get('kind') === 'pph21')),
            F::pct('rate', 'Tarif')->req()->tune(fn ($c) => $c->live(onBlur: true)->afterStateUpdated($count)),
            F::money('amount', 'PPh dipotong')->req(),
            F::select('ptkp', 'PTKP', array_combine(array_keys(Pph21::PTKP), array_keys(Pph21::PTKP)))->form()->tune(fn ($c) => $c->visible(fn (Get $get) => $get('kind') === 'pph21')),
            F::select('document_kind', 'Dokumen dasar', ['CommercialInvoice' => 'Faktur/invoice', 'TaxInvoice' => 'Faktur pajak'])->default('CommercialInvoice')->form(),
            F::text('document_number', 'Nomor dokumen')->form(),
            F::date('document_date', 'Tanggal dokumen')->form(),
            F::text('slip_number', 'Nomor bukti potong')->search()->help('Diisi setelah terbit di Coretax, atau dari bukti potong yang Anda terima.'),
            F::status(['belum' => 'Belum diekspor', 'diekspor' => 'Sudah diekspor', 'batal' => 'Batal'], ['belum' => 'warning', 'diekspor' => 'success', 'batal' => 'danger']),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function bulk(): array
    {
        $export = fn (string $kind, string $label, string $file) => Act::bulk($kind, $label, 'heroicon-m-document-arrow-down', function ($records) use ($kind, $file) {
            $xml = TaxSlipService::export($records, $kind);

            return response()->streamDownload(fn () => print ($xml), $file.'-'.now()->format('Ymd-His').'.xml', ['Content-Type' => 'application/xml']);
        });

        return [$export('unifikasi', 'XML Coretax BPPU', 'bppu'), $export('pph21', 'XML Coretax BP21', 'bp21')];
    }

    public static function rowActions(): array
    {
        return [
            Action::make('pembayaran')->label('Pembayaran')->icon('heroicon-m-banknotes')->url(fn (TaxSlip $record) => PaymentResource::getUrl('view', ['record' => $record->payment_id]))->visible(fn (TaxSlip $record) => (bool) $record->payment_id && Perm::can('akuntansi')),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status === 'batal';
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTaxSlip::route('/'),
        ];
    }
}
