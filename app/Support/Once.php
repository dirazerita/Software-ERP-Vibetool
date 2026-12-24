<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Mengunci satu baris dan membaca ulang isinya, supaya klik ganda tidak memproses transaksi yang sama dua kali. */
class Once
{
    public static function run(Model $model, Closure $do): mixed
    {
        return DB::transaction(function () use ($model, $do) {
            $fresh = $model->newQueryWithoutScopes()->lockForUpdate()->findOrFail($model->getKey());
            $mine = array_intersect_key($model->getAttributes(), $model->getDirty());
            $model->setRawAttributes($fresh->getAttributes(), true);
            $model->setRawAttributes($mine + $model->getAttributes());

            return $do();
        });
    }
}
