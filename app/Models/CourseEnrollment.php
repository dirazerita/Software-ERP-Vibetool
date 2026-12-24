<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseEnrollment extends BaseModel
{
    protected $table = 'course_enrollments';

    protected array $randomTokens = ['token'];

    protected $attributes = ['attempts' => 0, 'status' => 'belum'];

    protected $casts = ['due_at' => 'date', 'passed_at' => 'datetime', 'progress' => 'array'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
