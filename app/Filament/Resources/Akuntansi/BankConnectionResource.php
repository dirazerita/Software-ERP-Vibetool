<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\BankConnection;
use App\Services\BankSnapService;
use App\Support\Perm;
use App\Support\Rp;

class BankConnectionResource extends ErpResource
{
    protected static ?string $model = BankConnection::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pembayaran massal';

    public static int $order = 31;

    public static array $names = ['Sambungan API bank', 'Sambungan API bank'];

    public static function fields(): array
    {
        return [
            F::rel('account_id', 'Rekening di sini', 'account', 'name', fn ($q) => $q->where('subtype', 'bank'))->req(),
            F::select('bank', 'Bank', BankSnapService::names())->req(),
            F::select('environment', 'Lingkungan', ['uji' => 'Uji coba', 'asli' => 'Asli'])->req()->default('uji'),
            F::text('source_number', 'Nomor rekening')->req(),
            F::text('client_id', 'Client ID / X-CLIENT-KEY')->form(),
            F::text('client_secret', 'Client secret')->form()->tune(fn ($f) => $f->password()->autocomplete('new-password')->maxLength(1000)),
            F::area('private_key', 'Kunci privat (PEM)')->form()->help('Pasangan kunci publik yang Anda daftarkan di bank. Tersimpan terenkripsi dan tidak ditampilkan lagi.'),
            F::text('partner_id', 'X-PARTNER-ID')->form(),
            F::text('channel_id', 'CHANNEL-ID')->form()->help('Kosongkan untuk memakai nilai umum bank ini.'),
            F::text('base_url', 'Alamat API')->form()->help('Isi alamat produksi dari bank Anda. Untuk uji coba BCA, BRI, dan BNI boleh dikosongkan.'),
            F::kv('options', 'Alamat layanan khusus')->form()->help('Hanya bila bank memberi alamat berbeda, misalnya transfer-interbank: /openapi/v2.0/transfer-interbank'),
            F::money('balance', 'Saldo di bank')->list(),
            F::datetime('balance_at', 'Saldo per')->list(),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    /** Rahasia tidak pernah dikirim balik ke layar; isian kosong berarti tidak diubah. */
    public static function filling(array $data): array
    {
        return ['client_secret' => null, 'private_key' => null] + $data;
    }

    public static function saving(array $data): array
    {
        return array_filter($data, fn ($v, $k) => ! in_array($k, ['client_secret', 'private_key'], true) || filled($v), ARRAY_FILTER_USE_BOTH);
    }

    public static function viewActions(): array
    {
        return [
            Act::make('saldo', 'Periksa saldo', 'heroicon-m-arrow-path', fn (BankConnection $record) => 'Saldo '.Rp::f(BankSnapService::balance($record)).'.', null, 'primary')->visible(fn () => Perm::can('akuntansi', 'proses')),
            Act::make('mutasi', 'Tarik mutasi', 'heroicon-m-arrow-down-tray', function (BankConnection $record) {
                $r = BankSnapService::pull($record);

                return "{$r['baru']} mutasi baru, {$r['cocok']} langsung cocok.";
            })->visible(fn () => Perm::can('akuntansi', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBankConnection::route('/'),
            'create' => Pages\CreateBankConnection::route('/baru'),
            'view' => Pages\ViewBankConnection::route('/{record}'),
            'edit' => Pages\EditBankConnection::route('/{record}/ubah'),
        ];
    }
}
