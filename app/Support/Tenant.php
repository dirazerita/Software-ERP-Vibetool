<?php

namespace App\Support;

use App\Models\Company;

/** Perusahaan yang sedang dibuka. Diisi middleware, API, portal, dan perintah terjadwal. */
class Tenant
{
    protected static ?Company $company = null;

    public static function set(?Company $company): void
    {
        static::$company = $company;
        Perm::flush();
    }

    public static function get(): ?Company
    {
        return static::$company;
    }

    public static function id(): ?int
    {
        return static::$company?->getKey();
    }

    public static function require(): Company
    {
        return static::$company ?? throw new \RuntimeException('Perusahaan belum dipilih.');
    }

    /** Jalankan pekerjaan di dalam perusahaan lain, lalu kembali ke semula. */
    public static function run(Company $company, callable $work): mixed
    {
        $before = static::$company;
        static::set($company);

        try {
            return $work($company);
        } finally {
            static::set($before);
        }
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return data_get(static::$company?->settings, $key, $default);
    }
}
