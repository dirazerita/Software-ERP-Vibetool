<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;

class SignRequest extends BaseModel
{
    protected $table = 'sign_requests';

    protected $attributes = [
        'status' => 'menunggu',
    ];

    protected $casts = [
        'signed_at' => 'datetime',
    ];

    public function signable(): MorphTo
    {
        return $this->morphTo();
    }
}
