<?php

namespace App\Filament\Resources\Dokumen;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Contract;
use App\Services\MekariService;
use App\Services\PortalService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

class ContractResource extends ErpResource
{
    protected static ?string $model = Contract::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    public static ?string $module = 'dokumen';

    public static ?string $cluster_ = 'Kontrak';

    public static int $order = 20;

    public static array $names = ['Kontrak', 'Kontrak'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::text('title', 'Judul')->req()->search(),
            F::select('kind', 'Jenis', ['penjualan' => 'Penjualan', 'pembelian' => 'Pembelian', 'kerja' => 'Kerja', 'sewa' => 'Sewa', 'lain' => 'Lainnya'])->default('penjualan')->filter(),
            F::rel('partner_id', 'Mitra', 'partner')->filter(),
            F::rel('employee_id', 'Karyawan', 'employee')->form(),
            F::date('starts_at', 'Mulai'),
            F::date('ends_at', 'Berakhir')->filter()->column(fn ($c) => $c->color(fn (Contract $record) => $record->ends_at && $record->ends_at < now()->addDays((int) $record->notice_days) ? 'danger' : null)),
            F::money('value', 'Nilai')->default(0),
            F::num('notice_days', 'Ingatkan (hari sebelumnya)')->default(30)->form(),
            F::select('status', 'Status', ['draft' => 'Draf', 'aktif' => 'Aktif', 'berakhir' => 'Berakhir', 'batal' => 'Batal'])->default('draft')->filter(),
            F::file('file', 'Berkas kontrak'),
            F::area('terms', 'Isi/klausul')->tune(fn ($c) => $c->rows(10)),
        ];
    }

    public static function viewActions(): array
    {
        return [
            Act::make('ttd', 'Minta tanda tangan', 'heroicon-m-pencil', function (Contract $record, array $data) {
                if ($data['cara'] === 'biasa') {
                    PortalService::requestSignature($record, $data);

                    return 'Tautan tanda tangan dibuat. Lihat di menu Tanda tangan.';
                }
                MekariService::send($record, $data);

                return $data['cara'] === 'psre' ? 'Dikirim lewat Mekari Sign. Penanda tangan menerima email.' : 'Permintaan e-Meterai dikirim. Berkasnya muncul di menu Tanda tangan.';
            }, null, 'primary', [
                Radio::make('cara')->label('Cara')->options(['biasa' => 'Tautan tanda tangan'] + (MekariService::ready() ? ['psre' => 'Tersertifikasi (Mekari Sign)', 'meterai' => 'Bubuhkan e-Meterai'] : []))->default('biasa')->required()->live()
                    ->helperText(MekariService::ready() ? 'Bubuhkan e-Meterai dulu, baru minta tanda tangan.' : 'Tanda tangan tersertifikasi dan e-Meterai aktif setelah kunci Mekari diisi di Pengaturan.'),
                TextInput::make('nama')->label('Nama penanda tangan')->required(fn (Get $get) => $get('cara') !== 'meterai')->visible(fn (Get $get) => $get('cara') !== 'meterai'),
                TextInput::make('email')->label('Email')->email()->required(fn (Get $get) => $get('cara') === 'psre')->visible(fn (Get $get) => $get('cara') !== 'meterai'),
                TextInput::make('telepon')->label('Telepon')->tel()->visible(fn (Get $get) => $get('cara') === 'psre'),
            ])->visible(fn () => Perm::can('dokumen', 'proses')),
            Action::make('cetak')->label('Cetak / PDF')->icon('heroicon-m-printer')->color('gray')->url(fn (Contract $record) => route('cetak.kontrak', $record))->openUrlInNewTab(),
            Act::make('perpanjang', 'Perpanjang', 'heroicon-m-arrow-path', fn (Contract $record, array $data) => $record->update(['ends_at' => $data['sampai'], 'status' => 'aktif']) ? 'Kontrak diperpanjang.' : null, null, 'gray', [DatePicker::make('sampai')->label('Sampai tanggal')->required()])->visible(fn () => Perm::can('dokumen', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContract::route('/'),
            'create' => Pages\CreateContract::route('/baru'),
            'view' => Pages\ViewContract::route('/{record}'),
            'edit' => Pages\EditContract::route('/{record}/ubah'),
        ];
    }
}
