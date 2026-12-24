<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiningTable extends BaseModel
{
    protected $table = 'dining_tables';

    protected array $randomTokens = ['token'];

    protected $attributes = [
        'seats' => 4,
        'is_active' => true,
    ];

    protected $casts = [
        'seats' => 'integer',
        'is_active' => 'boolean',
    ];

    public function posRegister(): BelongsTo
    {
        return $this->belongsTo(PosRegister::class, 'pos_register_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(DiningOrder::class, 'dining_table_id');
    }

    public function label(): string
    {
        return 'Meja '.$this->code;
    }
}
