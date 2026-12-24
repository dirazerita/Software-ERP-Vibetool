<?php

namespace App\Filament\Resources\Lingkungan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Incident;
use App\Services\SafetyService;
use App\Support\Perm;

class IncidentResource extends ErpResource
{
    protected static ?string $model = Incident::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Keselamatan kerja';

    public static int $order = 30;

    public static array $names = ['Insiden', 'Insiden'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search()->list(),
            F::datetime('occurred_at', 'Kejadian')->req()->default(fn () => now())->filter(),
            F::select('kind', 'Jenis', SafetyService::KINDS)->req()->filter(),
            F::text('place', 'Tempat')->req()->search(),
            F::rel('branch_id', 'Cabang', 'branch')->filter(),
            F::rel('employee_id', 'Karyawan yang terlibat', 'employee')->search(),
            F::area('description', 'Apa yang terjadi')->req(),
            F::text('injury', 'Cedera')->more(),
            F::num('lost_days', 'Hari kerja hilang')->default(0),
            F::money('cost', 'Kerugian')->default(0)->more(),
            F::area('direct_cause', 'Penyebab langsung')->more(),
            F::area('root_cause', 'Akar masalah')->more(),
            F::datetime('reported_at', 'Dilaporkan ke Disnaker')->more()->help('Kecelakaan kerja wajib dilaporkan paling lambat 2 x 24 jam. Pelaporannya tetap Anda lakukan sendiri.'),
            F::status(['terbuka' => 'Terbuka', 'selesai' => 'Selesai']),
            F::lines('actions', 'Tindakan perbaikan', [F::text('action', 'Tindakan')->req(), F::rel('employee_id', 'Penanggung jawab', 'employee'), F::date('due_date', 'Tenggat'), F::date('done_at', 'Selesai')]),
        ];
    }

    public static function viewActions(): array
    {
        return [Act::make('tutup', 'Tutup insiden', 'heroicon-m-check', fn (Incident $record) => SafetyService::close($record), 'Insiden ditutup.', 'success')->visible(fn (Incident $record) => $record->status === 'terbuka' && Perm::can('lingkungan', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIncident::route('/'),
            'create' => Pages\CreateIncident::route('/baru'),
            'view' => Pages\ViewIncident::route('/{record}'),
            'edit' => Pages\EditIncident::route('/{record}/ubah'),
        ];
    }
}
