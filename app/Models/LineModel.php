<?php

namespace App\Models;

use App\Models\Concerns\PlainDates;
use Illuminate\Database\Eloquent\Model;

/** Induk baris rincian; pembatasan perusahaan mengikuti dokumen induknya. */
abstract class LineModel extends Model
{
    use PlainDates;

    protected $guarded = ['id'];
}
