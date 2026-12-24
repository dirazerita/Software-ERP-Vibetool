<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseLesson;
use App\Models\Employee;
use App\Support\Once;

/** E-learning: peserta membaca materi, mengerjakan kuis, lalu mendapat sertifikat. */
class CourseService
{
    /** @return int peserta baru */
    public static function enroll(Course $course, array $employeeIds, mixed $due = null): int
    {
        if (! $course->is_active) {
            throw new BizException('Kursus ini belum dibuka.');
        }
        $n = 0;
        foreach (Employee::where('status', 'aktif')->whereIn('id', $employeeIds)->pluck('id') as $id) {
            $n += CourseEnrollment::firstOrCreate(['course_id' => $course->id, 'employee_id' => $id], ['due_at' => $due])->wasRecentlyCreated ? 1 : 0;
        }

        return $n;
    }

    /** Alamat video diubah menjadi pemutar bila berasal dari YouTube atau Vimeo. */
    public static function embed(?string $url): ?string
    {
        if (preg_match('#^https://(?:www\.)?(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([\w-]{6,20})#', (string) $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }

        return preg_match('#^https://(?:www\.)?vimeo\.com/(\d+)#', (string) $url, $m) ? 'https://player.vimeo.com/video/'.$m[1] : null;
    }

    public static function finishLesson(CourseEnrollment $e, CourseLesson $lesson): void
    {
        if ((int) $lesson->course_id !== (int) $e->course_id) {
            throw new BizException('Materi ini bukan bagian dari kursusnya.');
        }
        $done = array_values(array_unique([...($e->progress ?? []), $lesson->id]));
        $e->update(['progress' => $done, 'status' => $e->status === 'belum' ? 'berjalan' : $e->status]);
        $course = $e->course;
        // Kursus tanpa kuis selesai begitu semua materinya dibaca.
        if (! $course->questions()->exists() && static::lessonsDone($e)) {
            static::pass($e, 100);
        }
    }

    public static function lessonsDone(CourseEnrollment $e): bool
    {
        return ! array_diff($e->course->lessons()->pluck('id')->all(), $e->progress ?? []);
    }

    /** @param array<int, string> $answers id soal => huruf jawaban */
    public static function submitQuiz(CourseEnrollment $enrollment, array $answers): int
    {
        return Once::run($enrollment, function () use ($enrollment, $answers) {
            $course = $enrollment->course;
            $questions = $course->questions()->get();
            if ($enrollment->status === 'lulus') {
                throw new BizException('Anda sudah lulus kursus ini.');
            }
            if ($questions->isEmpty() || ! static::lessonsDone($enrollment)) {
                throw new BizException('Selesaikan semua materi dulu.');
            }
            if ($course->max_attempts > 0 && $enrollment->attempts >= $course->max_attempts) {
                throw new BizException('Kesempatan mengerjakan kuis sudah habis. Hubungi bagian SDM.');
            }
            if ($questions->contains(fn ($q) => ! in_array($answers[$q->id] ?? '', ['a', 'b', 'c', 'd'], true))) {
                throw new BizException('Masih ada soal yang belum dijawab.');
            }
            $right = $questions->filter(fn ($q) => $answers[$q->id] === $q->answer)->count();
            $score = (int) round($right / $questions->count() * 100);
            $enrollment->update(['attempts' => $enrollment->attempts + 1, 'score' => max($score, (int) $enrollment->score), 'status' => 'berjalan']);
            $score >= $course->pass_score && static::pass($enrollment, $score);

            return $score;
        });
    }

    protected static function pass(CourseEnrollment $e, int $score): void
    {
        $e->update(['status' => 'lulus', 'score' => $score, 'passed_at' => now(), 'certificate_no' => 'SRT/'.now()->format('Y').'/'.str_pad((string) $e->id, 5, '0', STR_PAD_LEFT)]);
    }
}
