<?php

namespace App\Models;

use App\Models\Concerns\Audits;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\FiresAutomation;
use App\Models\Concerns\HasNumber;
use App\Models\Concerns\HasSocial;
use App\Models\Concerns\PlainDates;
use Illuminate\Database\Eloquent\Model;

/** Induk semua data milik satu perusahaan (selalu tersaring per perusahaan aktif). */
abstract class BaseModel extends Model
{
    use Audits, BelongsToCompany, FiresAutomation, HasNumber, HasSocial, PlainDates;

    protected $guarded = ['id'];

    protected bool $audit = true;

    /** Kolom yang diisi otomatis dengan token acak saat dibuat. */
    protected array $randomTokens = [];

    public function auditEnabled(): bool
    {
        return $this->audit;
    }

    /** Nama singkat untuk jejak audit, notifikasi, dan pencarian. */
    public function label(): string
    {
        foreach (['number', 'name', 'title', 'subject', 'code'] as $key) {
            if (! empty($this->attributes[$key])) {
                return (string) $this->attributes[$key];
            }
        }

        return '#'.$this->getKey();
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            foreach ($model->randomTokens as $column) {
                $model->{$column} ??= bin2hex(random_bytes(20));
            }
        });
    }
}
