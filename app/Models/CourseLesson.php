<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseLesson extends LineModel
{
    protected $table = 'course_lessons';

    protected $attributes = ['position' => 1];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }
}
