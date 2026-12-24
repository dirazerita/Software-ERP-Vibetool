<?php

namespace App\Filament\Resources\Crm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\LeadStage;

class LeadStageResource extends ErpResource
{
    protected static ?string $model = LeadStage::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    public static ?string $module = 'crm';

    public static ?string $cluster_ = 'Pengaturan CRM';

    public static int $order = 80;

    public static array $names = ['Tahap', 'Tahap penjualan'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req(),
            F::num('position', 'Urutan')->default(0),
            F::pct('probability', 'Peluang')->default(0),
            F::select('kind', 'Jenis', ['terbuka' => 'Terbuka', 'menang' => 'Menang', 'kalah' => 'Kalah'])->default('terbuka')->req(),
            F::select('color', 'Warna', ['gray' => 'Abu-abu', 'info' => 'Biru', 'warning' => 'Kuning', 'primary' => 'Utama', 'success' => 'Hijau', 'danger' => 'Merah'])->default('gray'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageLeadStage::route('/'),
        ];
    }
}
