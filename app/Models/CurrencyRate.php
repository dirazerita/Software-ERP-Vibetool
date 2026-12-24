<?php

namespace App\Models;

class CurrencyRate extends BaseModel
{
    protected $table = 'currency_rates';

    protected $casts = [
        'date' => 'date',
        'rate' => 'float',
    ];
}
