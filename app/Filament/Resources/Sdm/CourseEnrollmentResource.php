<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\CourseEnrollment;
use Filament\Actions\Action;

class CourseEnrollmentResource extends ErpResource
{
    protected static ?string $model = CourseEnrollment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-check-badge';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Pengembangan';

    public static int $order = 53;

    public static array $names = ['Peserta kursus', 'Peserta kursus'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::rel('course_id', 'Kursus', 'course')->filter()->search(),
            F::rel('employee_id', 'Karyawan', 'employee')->filter()->search(),
            F::status(['belum' => 'Belum mulai', 'berjalan' => 'Berjalan', 'lulus' => 'Lulus']),
            F::num('score', 'Nilai'),
            F::num('attempts', 'Percobaan'),
            F::date('due_at', 'Batas waktu')->column(fn ($c) => $c->color(fn (CourseEnrollment $record) => $record->status !== 'lulus' && $record->due_at && $record->due_at < now()->startOfDay() ? 'danger' : null)),
            F::datetime('passed_at', 'Lulus pada')->more(),
            F::text('certificate_no', 'No. sertifikat')->search(),
        ];
    }

    public static function rowActions(): array
    {
        return [Action::make('sertifikat')->label('Sertifikat')->icon('heroicon-m-printer')->url(fn (CourseEnrollment $record) => route('sertifikat', $record->token))->openUrlInNewTab()->visible(fn (CourseEnrollment $record) => $record->status === 'lulus')];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCourseEnrollment::route('/')];
    }
}
