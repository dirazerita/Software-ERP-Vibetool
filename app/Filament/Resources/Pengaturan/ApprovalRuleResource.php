<?php

namespace App\Filament\Resources\Pengaturan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\ApprovalRule;

class ApprovalRuleResource extends ErpResource
{
    protected static ?string $model = ApprovalRule::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-hand-thumb-up';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Alur kerja';

    public static int $order = 40;

    public static array $names = ['Aturan persetujuan', 'Aturan persetujuan'];

    public static function fields(): array
    {
        return [
            F::select('doc_type', 'Untuk', collect(config('erp.documents'))->map(fn ($d) => $d['label'])->all() + ['pembayaran' => 'Pembayaran ke pemasok', 'cuti' => 'Cuti', 'lembur' => 'Lembur', 'klaim' => 'Klaim biaya'])->req()->filter(),
            F::money('min_amount', 'Mulai dari nilai')->default(0)->help('Untuk cuti berarti jumlah hari, untuk lembur jumlah jam.'),
            F::num('level', 'Tingkat')->default(1)->req()->help('Tingkat 1 menyetujui lebih dulu, lalu tingkat 2, dan seterusnya.'),
            F::rel('role_id', 'Peran penyetuju', 'role'),
            F::rel('user_id', 'Atau orang tertentu', 'user'),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageApprovalRule::route('/'),
        ];
    }
}
