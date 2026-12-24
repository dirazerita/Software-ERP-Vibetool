<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\CourierRate;

class CourierRateResource extends ErpResource
{
    protected static ?string $model = CourierRate::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-currency-dollar';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Pengiriman';

    public static int $order = 43;

    public static array $names = ['Tarif kurir', 'Tarif kurir'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('courier', 'Kurir')->req()->search()->filter()->help('Misalnya JNE atau Armada sendiri.'),
            F::text('service', 'Layanan')->req()->help('Misalnya REG.'),
            F::text('origin', 'Kota asal')->search()->help('Kosongkan bila berlaku dari mana saja.'),
            F::text('destination', 'Kota tujuan')->req()->search(),
            F::money('first_kg', 'Harga kg pertama')->req(),
            F::money('next_kg', 'Harga kg berikutnya')->help('Kosongkan bila sama.'),
            F::num('min_kg', 'Berat paling sedikit (kg)')->default(1),
            F::text('etd', 'Lama kirim'),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCourierRate::route('/'),
        ];
    }
}
