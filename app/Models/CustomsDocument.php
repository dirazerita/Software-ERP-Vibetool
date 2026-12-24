<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomsDocument extends BaseModel
{
    protected $table = 'customs_documents';

    protected $attributes = [
        'direction' => 'masuk',
        'currency' => 'IDR',
        'rate' => 1,
        'status' => 'draft',
    ];

    protected $casts = [
        'registration_date' => 'date',
        'proof_date' => 'date',
        'rate' => 'float',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CustomsLine::class, 'customs_document_id');
    }

    public function label(): string
    {
        return $this->doc_type.' '.$this->registration_number;
    }
}
