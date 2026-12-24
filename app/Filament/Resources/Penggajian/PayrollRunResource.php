<?php

namespace App\Filament\Resources\Penggajian;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\Exporter;
use App\Erp\F;
use App\Erp\Pick;
use App\Models\PayrollRun;
use App\Services\CoretaxService;
use App\Services\PayrollService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollRunResource extends ErpResource
{
    protected static ?string $model = PayrollRun::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    public static ?string $module = 'penggajian';

    public static ?string $cluster_ = 'Proses';

    public static int $order = 10;

    public static array $names = ['Penggajian', 'Penggajian'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search()->default(fn () => 'Gaji '.now()->translatedFormat('F Y')),
            F::select('kind', 'Jenis', ['bulanan' => 'Gaji bulanan', 'thr' => 'THR'])->req()->default('bulanan')->filter(),
            F::text('period', 'Bulan (tttt-bb)')->req()->default(fn () => now()->format('Y-m'))->tune(fn ($c) => $c->regex('/^\d{4}-(0[1-9]|1[0-2])$/')),
            F::date('date', 'Tanggal')->req()->default(fn () => now()->endOfMonth()),
            F::num('employees_count', 'Karyawan')->list(),
            F::money('gross', 'Bruto')->list()->total(),
            F::money('deductions', 'Potongan')->list(),
            F::money('employer_cost', 'BPJS perusahaan')->list(),
            F::money('net', 'Dibayar')->list()->total(),
            F::status(['draft' => 'Draf', 'posted' => 'Diposting', 'dibayar' => 'Dibayar'], ['posted' => 'info']),
        ];
    }

    public static function saved(Model $record): void
    {
        PayrollService::calculate($record);
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function viewActions(): array
    {
        $can = fn () => Perm::can('penggajian', 'proses');

        return [
            Act::make('hitung', 'Hitung ulang', 'heroicon-m-arrow-path', fn (PayrollRun $record) => PayrollService::calculate($record)->employees_count.' slip gaji dihitung.', null, 'gray')->visible(fn (PayrollRun $record) => $can() && $record->status === 'draft'),
            Act::make('posting', 'Posting', 'heroicon-m-check', fn (PayrollRun $record) => PayrollService::post($record), 'Penggajian diposting.', 'success', [], 'Jurnal gaji dibuat dan angsuran kasbon dipotong.')->visible(fn (PayrollRun $record) => $can() && $record->status === 'draft'),
            Act::make('bayar', 'Catat dibayar', 'heroicon-m-banknotes', fn (PayrollRun $record, array $data) => PayrollService::pay($record, (int) $data['account_id'], $data['tanggal']), 'Pembayaran gaji dicatat.', 'primary', [Pick::cash(), DatePicker::make('tanggal')->label('Tanggal')->default(now())->required()])->visible(fn (PayrollRun $record) => $can() && $record->status === 'posted'),
            Act::make('transfer', 'Daftar transfer', 'heroicon-m-arrow-down-tray', fn (PayrollRun $record) => Exporter::sheet(['Kode', 'Nama', 'Bank', 'Rekening', 'Atas nama', 'Jumlah'], PayrollService::transferRows($record), 'transfer-'.Str::slug($record->name)), null, 'gray'),
            Act::make('bupot', 'Rekap PPh 21', 'heroicon-m-document-arrow-down', fn (PayrollRun $record) => Exporter::sheet(['NIK', 'NPWP', 'Nama', 'PTKP', 'TER', 'Tarif %', 'Bruto', 'PPh 21'], CoretaxService::pph21($record->period), 'pph21-'.$record->period), null, 'gray')->visible(fn (PayrollRun $record) => $record->status !== 'draft'),
            Act::make('xml_bpmp', 'XML Coretax bulanan', 'heroicon-m-document-arrow-down', fn (PayrollRun $record) => static::xml(CoretaxService::monthly($record->period), 'bpmp-'.$record->period), null, 'gray')->visible(fn (PayrollRun $record) => $record->status !== 'draft'),
            Act::make('xml_bpa1', 'XML Coretax A1', 'heroicon-m-document-arrow-down', fn (PayrollRun $record) => static::xml(CoretaxService::yearly($record->period), 'bpa1-'.$record->period), null, 'gray')->visible(fn (PayrollRun $record) => $record->status !== 'draft'),
            Action::make('slip')->label('Cetak semua slip')->icon('heroicon-m-printer')->color('gray')->url(fn (PayrollRun $record) => route('cetak.slip-semua', $record))->openUrlInNewTab(),
        ];
    }

    protected static function xml(string $xml, string $name): StreamedResponse
    {
        return response()->streamDownload(fn () => print ($xml), $name.'.xml', ['Content-Type' => 'application/xml']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayrollRun::route('/'),
            'create' => Pages\CreatePayrollRun::route('/baru'),
            'view' => Pages\ViewPayrollRun::route('/{record}'),
            'edit' => Pages\EditPayrollRun::route('/{record}/ubah'),
        ];
    }
}
