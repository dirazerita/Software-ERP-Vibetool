<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Exceptions\BizException;
use App\Models\Course;
use App\Models\Employee;
use App\Services\CourseService;
use App\Support\Perm;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;

class CourseResource extends ErpResource
{
    protected static ?string $model = Course::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-play-circle';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Pengembangan';

    public static int $order = 52;

    public static array $names = ['Kursus', 'Kursus online'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::text('category', 'Kategori')->filter(),
            F::rel('department_id', 'Untuk departemen', 'department')->filter(),
            F::num('pass_score', 'Nilai lulus')->default(70)->tune(fn ($c) => $c->minValue(1)->maxValue(100)),
            F::num('max_attempts', 'Batas ulang kuis')->default(0)->form()->help('0 berarti tidak dibatasi.'),
            F::bool('is_active', 'Dibuka')->default(true)->filter(),
            F::area('description', 'Keterangan'),
            F::num('peserta', 'Peserta')->list()->column(fn ($c) => $c->state(fn (Course $record) => $record->enrollments()->count())->sortable(false)),
            F::num('lulus', 'Lulus')->list()->column(fn ($c) => $c->state(fn (Course $record) => $record->enrollments()->where('status', 'lulus')->count())->sortable(false)),
            F::lines('lessons', 'Materi', [
                F::num('position', 'Urutan')->default(1)->span(90),
                F::text('title', 'Judul')->req(),
                F::area('body', 'Isi'),
                F::text('video_url', 'Tautan video')->tune(fn ($c) => $c->url()->placeholder('https://youtu.be/...')),
                F::file('file', 'Berkas'),
            ])->section('Materi'),
            F::lines('questions', 'Soal kuis', [
                F::area('question', 'Pertanyaan')->req(),
                F::text('option_a', 'A')->req(),
                F::text('option_b', 'B')->req(),
                F::text('option_c', 'C'),
                F::text('option_d', 'D'),
                F::select('answer', 'Jawaban', ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D'])->req()->span(100),
            ])->section('Kuis')->help('Tanpa kuis, peserta lulus setelah semua materi dibaca.'),
        ];
    }

    public static function rowActions(): array
    {
        return [
            Act::make('daftarkan', 'Daftarkan', 'heroicon-m-user-plus', function (Course $record, array $data) {
                if (! $data['semua'] && ! $data['karyawan']) {
                    throw new BizException('Pilih karyawannya dulu.');
                }
                $ids = $data['semua'] ? Employee::where('status', 'aktif')->when($record->department_id, fn ($q, $d) => $q->where('department_id', $d))->pluck('id')->all() : $data['karyawan'];

                return CourseService::enroll($record, $ids, $data['tempo'] ?? null).' peserta didaftarkan.';
            }, null, 'primary', [
                Toggle::make('semua')->label('Semua karyawan yang dituju')->live(),
                Select::make('karyawan')->label('Karyawan')->multiple()->searchable()->options(fn () => Employee::where('status', 'aktif')->orderBy('name')->pluck('name', 'id'))->hidden(fn ($get) => $get('semua')),
                DatePicker::make('tempo')->label('Selesai paling lambat'),
            ])->visible(fn (Course $record) => $record->is_active && Perm::can('sdm', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCourse::route('/'),
            'create' => Pages\CreateCourse::route('/baru'),
            'edit' => Pages\EditCourse::route('/{record}/ubah'),
        ];
    }
}
