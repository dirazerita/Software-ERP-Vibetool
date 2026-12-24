<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\PeriodClosing;
use App\Services\AccountingService;
use App\Support\Perm;
use App\Support\Tenant;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;

class PeriodClosingResource extends ErpResource
{
    protected static ?string $model = PeriodClosing::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-lock-closed';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Data master';

    public static int $order = 64;

    public static array $names = ['Tutup buku', 'Tutup buku'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::text('name', 'Periode'),
            F::date('date_from', 'Dari'),
            F::date('date_to', 'Sampai'),
            F::rel('user_id', 'Ditutup oleh', 'user'),
            F::datetime('created_at', 'Waktu'),
        ];
    }

    public static function headerActions(): array
    {
        $can = fn () => Perm::can('akuntansi', 'setujui');

        return [
            Act::make('kunci', 'Kunci tanggal', 'heroicon-m-lock-closed', function (array $data) {
                Tenant::require()->saveSettings(['lock_date' => $data['tanggal'] ? Carbon::parse($data['tanggal'])->format('Y-m-d') : null]);
            }, 'Kunci periode disimpan.', 'gray', [DatePicker::make('tanggal')->label('Kunci semua transaksi sampai tanggal')->default(fn () => Tenant::setting('lock_date'))->helperText('Kosongkan untuk membuka kunci.')])->visible($can),
            Act::make('tutup', 'Tutup buku', 'heroicon-m-archive-box', fn (array $data) => AccountingService::closeYear(Carbon::parse($data['dari'])->format('Y-m-d'), Carbon::parse($data['sampai'])->format('Y-m-d'), $data['nama']) ? 'Buku ditutup dan laba dipindah ke laba ditahan.' : null, null, 'primary', [
                TextInput::make('nama')->label('Nama periode')->default(fn () => (string) (now()->year - 1))->required(), DatePicker::make('dari')->label('Dari')->default(now()->subYear()->startOfYear())->required(), DatePicker::make('sampai')->label('Sampai')->default(now()->subYear()->endOfYear())->required(),
            ])->visible($can),
        ];
    }

    public static function rowActions(): array
    {
        return [Act::make('buka', 'Buka lagi', 'heroicon-m-lock-open', fn (PeriodClosing $record) => AccountingService::reopen($record), 'Periode dibuka lagi.', 'danger', [], 'Jurnal penutup dibalik dan kunci periode dilepas.')->visible(fn () => Perm::can('akuntansi', 'setujui'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePeriodClosing::route('/'),
        ];
    }
}
