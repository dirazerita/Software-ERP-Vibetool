<?php

namespace App\Models\Concerns;

use App\Services\Numbering;

/** Memberi nomor otomatis pada data yang punya kolom number/code dan awalan di config/erp.php. */
trait HasNumber
{
    protected static function bootHasNumber(): void
    {
        static::creating(function ($model) {
            $key = $model->numberKey();
            if (! $key) {
                return;
            }
            $column = config('erp.numbering')[$key]['column'] ?? 'number';
            if (blank($model->{$column})) {
                $model->{$column} = Numbering::next($key, $model->date ?? null, $model->company_id);
            }
        });
    }

    public function numberKey(): ?string
    {
        $table = $this->getTable();
        foreach ([$table.'.'.($this->attributes['type'] ?? ''), $table.'.'.($this->attributes['kind'] ?? ''), $table] as $key) {
            if (isset(config('erp.numbering')[$key])) {
                return $key;
            }
        }

        return null;
    }
}
