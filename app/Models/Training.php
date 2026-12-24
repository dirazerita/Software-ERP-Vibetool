<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Training extends BaseModel
{
    protected $table = 'trainings';

    protected $attributes = [
        'cost' => 0,
        'status' => 'direncanakan',
    ];

    protected $casts = [
        'date' => 'date',
        'ends_at' => 'date',
        'cost' => 'float',
    ];

    public function participants(): HasMany
    {
        return $this->hasMany(TrainingParticipant::class, 'training_id');
    }
}
