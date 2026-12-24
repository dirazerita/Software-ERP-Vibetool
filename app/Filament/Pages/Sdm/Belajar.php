<?php

namespace App\Filament\Pages\Sdm;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseLesson;
use App\Models\Employee;
use App\Services\CourseService;
use Filament\Notifications\Notification;
use Livewire\Attributes\Url;

class Belajar extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $slug = 'belajar';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Saya';

    public static int $order = 2;

    public static string $label = 'Belajar';

    protected string $view = 'erp.belajar';

    #[Url(as: 'kursus')]
    public ?int $ikut = null;

    public ?int $materi = null;

    public bool $kuis = false;

    public array $jawaban = [];

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    protected function saya(): ?Employee
    {
        return Employee::where('user_id', auth()->id())->where('status', 'aktif')->first();
    }

    protected function peserta(): ?CourseEnrollment
    {
        return $this->ikut ? CourseEnrollment::with('course.lessons')->where('employee_id', $this->saya()?->id)->find($this->ikut) : null;
    }

    public function daftar(int $id): void
    {
        $me = $this->saya();
        $course = Course::where('is_active', true)->findOrFail($id);
        if ($me && Act::try(fn () => CourseService::enroll($course, [$me->id]))) {
            $this->buka(CourseEnrollment::where('course_id', $id)->where('employee_id', $me->id)->value('id'));
        }
    }

    public function buka(?int $id): void
    {
        $this->ikut = $id;
        $this->reset('materi', 'kuis', 'jawaban');
    }

    public function lihat(int $lesson): void
    {
        $this->materi = $lesson;
        $this->kuis = false;
    }

    public function selesai(int $lesson): void
    {
        $e = $this->peserta() ?? abort(404);
        $l = CourseLesson::where('course_id', $e->course_id)->findOrFail($lesson);
        Act::try(fn () => CourseService::finishLesson($e, $l));
        $next = $e->course->lessons->first(fn ($x) => ! in_array($x->id, $e->progress ?? [], true));
        $this->materi = $next?->id;
        $this->kuis = ! $next && $e->status !== 'lulus';
    }

    public function kirimKuis(): void
    {
        $e = $this->peserta() ?? abort(404);
        Act::try(function () use ($e) {
            $score = CourseService::submitQuiz($e, $this->jawaban);
            $ok = $score >= $e->course->pass_score;
            Notification::make()->title($ok ? "Lulus dengan nilai $score." : "Nilai Anda $score, belum mencapai {$e->course->pass_score}. Coba lagi.")->status($ok ? 'success' : 'warning')->persistent()->send();
            $this->jawaban = [];
            $this->kuis = ! $ok;
        });
    }

    protected function getViewData(): array
    {
        $me = $this->saya();
        $e = $me ? $this->peserta() : null;
        if ($e) {
            $this->materi && ! $e->course->lessons->contains('id', $this->materi) && $this->materi = null;
            $lesson = $this->kuis ? null : ($e->course->lessons->firstWhere('id', $this->materi) ?? $e->course->lessons->first());

            return ['me' => $me, 'e' => $e, 'l' => $lesson, 'soal' => $this->kuis ? $e->course->questions()->get() : collect(), 'adaKuis' => $e->course->questions()->exists(), 'siapKuis' => CourseService::lessonsDone($e)];
        }

        return [
            'me' => $me, 'e' => null, 'punya' => $me ? CourseEnrollment::with('course.lessons')->where('employee_id', $me->id)->latest('id')->get() : collect(),
            'tersedia' => $me ? Course::where('is_active', true)->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', $me->department_id))->whereDoesntHave('enrollments', fn ($q) => $q->where('employee_id', $me->id))->withCount('lessons')->orderBy('name')->get() : collect(),
        ];
    }
}
