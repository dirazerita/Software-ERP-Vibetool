<?php

namespace App\Filament\Resources\Pabean;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\CustomsDocument;
use App\Services\CustomsService;
use App\Support\Perm;
use Illuminate\Database\Eloquent\Model;

class CustomsDocumentResource extends ErpResource
{
    protected static ?string $model = CustomsDocument::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    public static ?string $module = 'pabean';

    public static ?string $cluster_ = 'Dokumen pabean';

    public static int $order = 10;

    public static array $names = ['Dokumen pabean', 'Dokumen pabean'];

    public static function fields(): array
    {
        return [
            F::select('direction', 'Arah', ['masuk' => 'Pemasukan', 'keluar' => 'Pengeluaran'])->req()->default('masuk')->filter(),
            F::select('doc_type', 'Jenis dokumen', CustomsService::types())->req()->filter(),
            F::text('registration_number', 'Nomor pendaftaran')->req()->search(),
            F::date('registration_date', 'Tanggal pendaftaran')->req()->filter(),
            F::text('aju_number', 'Nomor pengajuan')->search()->more(),
            F::text('office', 'Kantor pabean')->more(),
            F::rel('document_id', 'Penerimaan atau surat jalan', 'document', 'number', fn ($q) => $q->whereIn('type', ['penerimaan', 'pengiriman', 'retur_beli', 'retur_jual']))->help('Barangnya terisi sendiri bila rincian dikosongkan.'),
            F::text('proof_number', 'Nomor bukti')->help('Kosongkan untuk memakai nomor penerimaan atau surat jalan.')->more(),
            F::date('proof_date', 'Tanggal bukti')->more(),
            F::rel('partner_id', 'Pemasok atau penerima', 'partner')->filter()->search(),
            F::text('currency', 'Mata uang')->default('IDR')->req(),
            F::num('rate', 'Kurs')->default(1)->more(),
            F::status(['draft' => 'Draf', 'selesai' => 'Selesai']),
            F::lines('lines', 'Barang', [F::rel('product_id', 'Produk', 'product')->req(), F::num('qty', 'Jumlah')->req(), F::money('value', 'Nilai')->default(0), F::text('hs_code', 'Pos tarif/HS')]),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function saving(array $data): array
    {
        return CustomsService::complete($data);
    }

    public static function saved(Model $record): void
    {
        CustomsService::fill($record);
    }

    public static function locked(Model $record): bool
    {
        return $record->status === 'selesai';
    }

    public static function viewActions(): array
    {
        return [
            Act::make('selesai', 'Tandai selesai', 'heroicon-m-check', fn (CustomsDocument $record) => CustomsService::finish($record), 'Dokumen masuk ke laporan pabean.', 'primary')->visible(fn (CustomsDocument $record) => $record->status === 'draft' && Perm::can('pabean', 'proses')),
            Act::make('buka', 'Buka lagi', 'heroicon-m-lock-open', fn (CustomsDocument $record) => $record->update(['status' => 'draft']), 'Dokumen bisa diubah lagi. Perubahannya tercatat.', 'gray', [], true)->visible(fn (CustomsDocument $record) => $record->status === 'selesai' && Perm::can('pabean', 'setujui')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomsDocument::route('/'),
            'create' => Pages\CreateCustomsDocument::route('/baru'),
            'view' => Pages\ViewCustomsDocument::route('/{record}'),
            'edit' => Pages\EditCustomsDocument::route('/{record}/ubah'),
        ];
    }
}
