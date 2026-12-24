<?php

namespace App\Models\Concerns;

use Carbon\Carbon;

/** Simpan kolom bertipe date sebagai Y-m-d di semua basis data, supaya filter rentang tanggal selalu tepat. */
trait PlainDates
{
    public function setAttribute($key, $value)
    {
        if ($value !== null && $value !== '' && ($this->getCasts()[$key] ?? null) === 'date') {
            $this->attributes[$key] = Carbon::parse($value)->format('Y-m-d');

            return $this;
        }

        return parent::setAttribute($key, $value === '' && isset($this->getCasts()[$key]) ? null : $value);
    }
}
