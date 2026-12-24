<?php

namespace App\Filament\Pages\Pengaturan;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Models\Branch;
use App\Models\Role;
use App\Services\UserService;
use App\Support\Perm;
use App\Support\Tenant;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

class Pengguna extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $slug = 'pengguna';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Pengguna';

    public static int $order = 30;

    public static string $label = 'Pengguna';

    protected string $view = 'erp.pengguna';

    protected function getHeaderActions(): array
    {
        return [Act::make('undang', 'Tambah pengguna', 'heroicon-m-user-plus', function (array $data) {
            return UserService::add($data);
        }, null, 'primary', [
            TextInput::make('name')->label('Nama')->required()->maxLength(150), TextInput::make('email')->label('Email')->email()->required(),
            TextInput::make('password')->label('Kata sandi awal')->password()->revealable()->minLength(8)->helperText('Wajib untuk email yang belum terdaftar. Pengguna bisa menggantinya di profil.'),
            Select::make('role_id')->label('Peran')->options(fn () => Role::pluck('name', 'id'))->required(), Select::make('branch_id')->label('Cabang')->options(fn () => Branch::pluck('name', 'id')),
        ])->visible(fn () => Perm::can('pengaturan', 'buat'))];
    }

    public function peran(int $userId, $roleId): void
    {
        abort_unless(Perm::can('pengaturan', 'ubah'), 403);
        Act::try(fn () => UserService::setRole($userId, (int) $roleId)) && Notification::make()->title('Peran diganti.')->success()->send();
    }

    public function keluarkan(int $userId): void
    {
        abort_unless(Perm::can('pengaturan', 'hapus'), 403);
        Act::try(fn () => UserService::remove($userId)) && Notification::make()->title('Pengguna dikeluarkan dari perusahaan ini.')->success()->send();
    }

    protected function getViewData(): array
    {
        return ['pengguna' => Tenant::require()->users()->orderBy('name')->get(), 'perans' => Role::orderBy('id')->pluck('name', 'id')];
    }
}
