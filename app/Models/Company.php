<?php

namespace App\Models;

use App\Models\Concerns\PlainDates;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model implements HasName
{
    use PlainDates;

    protected $guarded = ['id'];

    protected $casts = ['settings' => 'encrypted:array', 'is_active' => 'boolean'];

    public function getFilamentName(): string
    {
        return $this->name;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role_id', 'branch_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Company::class, 'parent_id');
    }

    public function saveSettings(array $values): void
    {
        $settings = $this->settings ?? [];
        foreach ($values as $key => $value) {
            data_set($settings, $key, $value);
        }
        $this->update(['settings' => $settings]);
    }
}
