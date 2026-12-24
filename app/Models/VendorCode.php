<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorCode extends BaseModel
{
    protected $table = 'vendor_codes';

    protected bool $audit = false;

    protected $attributes = ['tries' => 0];

    protected $casts = ['expires_at' => 'datetime'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }
}
