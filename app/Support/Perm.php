<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Hak akses per modul: "{modul}.{aksi}". Bintang (*) berarti semuanya. */
class Perm
{
    public const MODULES = [
        'crm' => 'CRM',
        'penjualan' => 'Penjualan',
        'pos' => 'Kasir (POS)',
        'pembelian' => 'Pembelian',
        'persediaan' => 'Persediaan & Gudang',
        'manufaktur' => 'Manufaktur',
        'akuntansi' => 'Akuntansi & Keuangan',
        'sdm' => 'SDM',
        'penggajian' => 'Penggajian',
        'proyek' => 'Proyek',
        'layanan' => 'Layanan & Aset Operasional',
        'dokumen' => 'Dokumen & Kolaborasi',
        'pabean' => 'Kawasan berikat',
        'lingkungan' => 'Emisi & K3',
        'studio' => 'Studio (aplikasi sendiri)',
        'laporan' => 'Laporan & Analitik',
        'pengaturan' => 'Pengaturan',
    ];

    public const ACTIONS = [
        'lihat' => 'Lihat',
        'buat' => 'Buat',
        'ubah' => 'Ubah',
        'hapus' => 'Hapus',
        'proses' => 'Posting/konfirmasi',
        'setujui' => 'Setujui',
    ];

    protected static array $cache = [];

    public static function flush(): void
    {
        static::$cache = [];
    }

    public static function role(?User $user = null): ?Role
    {
        $user ??= auth()->user();
        $company = Tenant::id();
        if (! $user || ! $company) {
            return null;
        }
        $key = $user->getKey().':'.$company;
        if (! array_key_exists($key, static::$cache)) {
            $roleId = DB::table('company_user')->where('company_id', $company)->where('user_id', $user->getKey())->value('role_id');
            static::$cache[$key] = $roleId ? Role::withoutGlobalScopes()->where('company_id', $company)->find($roleId) : null;
        }

        return static::$cache[$key];
    }

    public static function can(string $module, string $action = 'lihat', ?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }
        if ($user->is_super) {
            return true;
        }
        $have = static::role($user)?->permissions ?? [];

        return in_array('*', $have, true)
            || in_array($module.'.*', $have, true)
            || in_array($module.'.'.$action, $have, true);
    }

    public static function authorize(string $module, string $action = 'lihat'): void
    {
        abort_unless(static::can($module, $action), 403, 'Anda tidak punya hak akses untuk tindakan ini.');
    }
}
