<?php

namespace App\Filament\Resources\Lingkungan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\EmissionOffset;

class EmissionOffsetResource extends ErpResource
{
    protected static ?string $model = EmissionOffset::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-gift';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Emisi karbon';

    public static int $order = 14;

    public static array $names = ['Kredit karbon', 'Kredit karbon'];

    public static function fields(): array
    {
        return [
            F::date('date', 'Tanggal beli')->req()->default(fn () => now()),
            F::text('name', 'Proyek')->req()->search(),
            F::text('registry', 'Registri')->help('Misalnya SRN PPI atau IDXCarbon.'),
            F::text('serial', 'Nomor unit')->search(),
            F::num('tons', 'Jumlah (ton CO2e)')->req()->total(),
            F::money('price', 'Harga per ton')->default(0),
            F::rel('partner_id', 'Penjual', 'partner')->form(),
            F::date('retired_at', 'Dipakai (retired)')->help('Hanya kredit yang sudah dipakai yang mengurangi emisi bersih.'),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEmissionOffset::route('/'),
        ];
    }
}
