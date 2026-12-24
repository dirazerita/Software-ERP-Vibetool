<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Aplikasi buatan pengguna: kolom, tahap, dan hak aksesnya disimpan sebagai data. */
class StudioModule extends BaseModel
{
    protected $table = 'studio_modules';

    protected array $randomTokens = ['token'];

    protected $attributes = [
        'icon' => 'heroicon-o-squares-2x2',
        'prefix' => 'DATA',
        'public_form' => false,
        'last_number' => 0,
        'is_active' => true,
        'position' => 0,
    ];

    protected $casts = [
        'fields' => 'array',
        'statuses' => 'array',
        'access' => 'array',
        'public_form' => 'boolean',
        'last_number' => 'integer',
        'is_active' => 'boolean',
        'position' => 'integer',
    ];

    public function records(): HasMany
    {
        return $this->hasMany(StudioRecord::class, 'studio_module_id');
    }
}
