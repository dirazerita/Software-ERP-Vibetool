<?php

namespace App\Filament\Resources\Dokumen;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\SignRequest;
use App\Services\MekariService;
use App\Support\Perm;
use Filament\Actions\Action;

class SignRequestResource extends ErpResource
{
    protected static ?string $model = SignRequest::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-pencil';

    public static ?string $module = 'dokumen';

    public static ?string $cluster_ = 'Kontrak';

    public static int $order = 21;

    public static array $names = ['Tanda tangan', 'Tanda tangan'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::text('title', 'Dokumen')->search(),
            F::text('signer_name', 'Penanda tangan')->search(),
            F::text('signer_email', 'Email'),
            F::select('method', 'Cara', ['biasa' => 'Tautan', 'psre' => 'Tersertifikasi', 'meterai' => 'e-Meterai'], ['psre' => 'success', 'meterai' => 'info'])->filter(),
            F::status(['menunggu' => 'Menunggu', 'ditandatangani' => 'Ditandatangani', 'batal' => 'Batal']),
            F::datetime('signed_at', 'Waktu tanda tangan'),
            F::text('ip', 'Alamat IP')->more(),
        ];
    }

    public static function rowActions(): array
    {
        return [
            Action::make('tautan')->label('Buka halaman')->icon('heroicon-m-link')->url(fn (SignRequest $record) => route('ttd', $record->token))->openUrlInNewTab()->visible(fn (SignRequest $record) => $record->method === 'biasa'),
            Action::make('berkas')->label('Unduh berkas')->icon('heroicon-m-arrow-down-tray')->url(fn (SignRequest $record) => route('berkas.ttd', $record))->openUrlInNewTab()->visible(fn (SignRequest $record) => (bool) $record->file),
            Act::make('periksa', 'Periksa status', 'heroicon-m-arrow-path', function (SignRequest $record) {
                MekariService::refreshSign($record);

                return ['ditandatangani' => 'Sudah selesai. Berkasnya bisa diunduh.', 'batal' => 'Permintaan ini ditolak atau dibatalkan.'][$record->refresh()->status] ?? 'Masih menunggu.';
            })->visible(fn (SignRequest $record) => $record->external_id && $record->status === 'menunggu'),
            Act::make('batal', 'Batalkan', 'heroicon-m-x-mark', fn (SignRequest $record) => MekariService::void($record), 'Permintaan dibatalkan.', 'danger', [], true)->visible(fn (SignRequest $record) => $record->status === 'menunggu' && Perm::can('dokumen', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSignRequest::route('/'),
        ];
    }
}
