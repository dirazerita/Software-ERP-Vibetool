<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Training;

class TrainingResource extends ErpResource
{
    protected static ?string $model = Training::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Pengembangan';

    public static int $order = 51;

    public static array $names = ['Pelatihan', 'Pelatihan'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::text('trainer', 'Pemateri'),
            F::date('date', 'Mulai')->req()->filter(),
            F::date('ends_at', 'Selesai'),
            F::text('location', 'Tempat'),
            F::money('cost', 'Biaya')->default(0),
            F::select('status', 'Status', ['direncanakan' => 'Direncanakan', 'berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'batal' => 'Batal'])->default('direncanakan')->filter(),
            F::area('material', 'Materi'),
            F::lines('participants', 'Peserta', [
                F::rel('employee_id', 'Karyawan', 'employee')->req(),
                F::num('score', 'Nilai')->span(110),
                F::bool('passed', 'Lulus')->span(90),
                F::text('certificate_no', 'No. sertifikat'),
            ]),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTraining::route('/'),
            'create' => Pages\CreateTraining::route('/baru'),
            'edit' => Pages\EditTraining::route('/{record}/ubah'),
        ];
    }
}
