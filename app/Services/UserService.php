<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Role;
use App\Models\User;
use App\Support\Perm;
use App\Support\Tenant;

/** Anggota perusahaan dan perannya. */
class UserService
{
    /** Orang tidak boleh memberi hak yang tidak ia miliki sendiri. */
    public static function assertGrant(array $permissions): void
    {
        $me = auth()->user();
        if (! $me || $me->is_super || in_array('*', Perm::role($me)->permissions ?? [], true)) {
            return;
        }
        foreach ($permissions as $p) {
            [$module, $action] = array_pad(explode('.', $p), 2, null);
            $actions = $action === '*' ? array_keys(Perm::ACTIONS) : [$action];
            foreach ($actions as $a) {
                if ($p === '*' || ! Perm::can($module, (string) $a)) {
                    throw new BizException('Anda tidak bisa memberi hak akses yang tidak Anda miliki.');
                }
            }
        }
    }

    public static function add(array $data): string
    {
        $role = Role::findOrFail($data['role_id']);
        static::assertGrant($role->permissions ?? []);
        $company = Tenant::require();
        $user = User::where('email', $data['email'])->first();
        if (! $user) {
            if (strlen($data['password'] ?? '') < 8) {
                throw new BizException('Isi kata sandi awal minimal 8 huruf.');
            }
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'is_active' => true]);
        }
        if ($company->users()->whereKey($user->id)->exists()) {
            throw new BizException('Pengguna ini sudah ada di perusahaan ini.');
        }
        $company->users()->attach($user->id, ['role_id' => $role->id, 'branch_id' => $data['branch_id'] ?? null]);

        return $user->name.' ditambahkan sebagai '.$role->name.'.';
    }

    public static function setRole(int $userId, int $roleId): void
    {
        $role = Role::findOrFail($roleId);
        static::assertGrant($role->permissions ?? []);
        static::assertOther($userId);
        if (! in_array('*', $role->permissions ?? [], true)) {
            static::keepOwner($userId);
        }
        Tenant::require()->users()->updateExistingPivot($userId, ['role_id' => $role->id]);
        Perm::flush();
    }

    public static function remove(int $userId): void
    {
        if ($userId === (int) auth()->id()) {
            throw new BizException('Anda tidak bisa mengeluarkan diri sendiri.');
        }
        static::assertOther($userId);
        static::keepOwner($userId);
        Tenant::require()->users()->detach($userId);
    }

    /** Pengguna berhak penuh hanya boleh diubah oleh sesama pemegang hak penuh. */
    protected static function assertOther(int $userId): void
    {
        $member = Tenant::require()->users()->whereKey($userId)->first() ?? throw new BizException('Pengguna tidak ditemukan di perusahaan ini.');
        static::assertGrant(Role::find($member->pivot->role_id)->permissions ?? []);
    }

    protected static function keepOwner(int $userId): void
    {
        $owners = Role::all()->filter(fn ($r) => in_array('*', $r->permissions ?? [], true))->pluck('id');
        $left = Tenant::require()->users()->whereKeyNot($userId)->where('users.is_active', true)->wherePivotIn('role_id', $owners)->exists();
        if (! $left) {
            throw new BizException('Harus ada minimal satu pengguna dengan akses penuh.');
        }
    }
}
