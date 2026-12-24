<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToCompany
{
    protected static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query) {
            if ($id = Tenant::id()) {
                $query->where($query->getModel()->getTable().'.company_id', $id);
            }
        });

        static::creating(function ($model) {
            $model->company_id ??= Tenant::id();
        });

        // Data satu perusahaan tidak boleh dipindah atau diubah dari perusahaan lain.
        static::saving(function ($model) {
            if (Tenant::id() && $model->company_id && (int) $model->company_id !== Tenant::id()) {
                throw new \RuntimeException('Data ini milik perusahaan lain.');
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
