<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\CurrencyRate;
use App\Services\AccountingService;
use App\Services\PriceService;
use App\Support\Perm;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

class CurrencyRateResource extends ErpResource
{
    protected static ?string $model = CurrencyRate::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-currency-dollar';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Data master';

    public static int $order = 63;

    public static array $names = ['Kurs', 'Kurs mata uang'];

    public static function fields(): array
    {
        return [
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::select('currency', 'Mata uang', [])->opts(fn () => PriceService::currencyOptions())->req()->filter(),
            F::num('rate', 'Kurs ke Rupiah')->req(),
        ];
    }

    public static function headerActions(): array
    {
        return [Act::make('sesuaikan', 'Sesuaikan saldo ke kurs baru', 'heroicon-m-scale', fn (array $data) => AccountingService::revalueCurrency($data['mata_uang'], (float) $data['kurs'], $data['tanggal']) ? 'Jurnal penyesuaian kurs dibuat dan otomatis dibalik esok harinya.' : 'Tidak ada saldo mata uang itu.', null, 'gray', [
            Select::make('mata_uang')->label('Mata uang')->options(fn () => PriceService::currencyOptions())->required(), TextInput::make('kurs')->label('Kurs akhir periode')->numeric()->required(), DatePicker::make('tanggal')->label('Tanggal')->default(now()->endOfMonth())->required(),
        ])->visible(fn () => Perm::can('akuntansi', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCurrencyRate::route('/'),
        ];
    }
}
