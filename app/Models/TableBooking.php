<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TableBooking extends BaseModel
{
    protected $table = 'table_bookings';

    protected $attributes = [
        'guests' => 2,
        'status' => 'dipesan',
    ];

    protected $casts = [
        'date' => 'date',
        'guests' => 'integer',
    ];

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }
}
