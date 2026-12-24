<?php

namespace App\Filament\Resources\Pengaturan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Automation;
use App\Models\Role;
use App\Services\AutomationService;
use Filament\Schemas\Components\Utilities\Get;

class AutomationResource extends ErpResource
{
    protected static ?string $model = Automation::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Alur kerja';

    public static int $order = 41;

    public static array $names = ['Otomasi', 'Otomasi'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::select('event', 'Saat', AutomationService::eventOptions())->req()->filter(),
            F::text('field', 'Kolom yang diperiksa')->form()->help('Contoh: total, status, priority. Kosongkan bila selalu berlaku.'),
            F::select('operator', 'Syarat', ['=' => 'sama dengan', '!=' => 'tidak sama', '>' => 'lebih dari', '>=' => 'minimal', '<' => 'kurang dari', '<=' => 'maksimal', 'berisi' => 'berisi'])->default('=')->form(),
            F::text('value', 'Nilai')->form(),
            F::select('action', 'Maka', ['notifikasi' => 'Beri tahu pengguna', 'aktivitas' => 'Buat aktivitas', 'tugas' => 'Buat tugas', 'email' => 'Kirim email', 'whatsapp' => 'Kirim WhatsApp', 'isi_kolom' => 'Isi kolom'])->req()->default('notifikasi')->tune(fn ($c) => $c->live()),
            F::area('params.pesan', 'Pesan')->help('Bisa memakai {number}, {total}, {partner.name}, {label}.'),
            F::select('params.role_id', 'Peran yang diberi tahu', [])->form()->opts(fn () => Role::pluck('name', 'id')->all())->tune(fn ($c) => $c->visible(fn (Get $get) => $get('action') === 'notifikasi')->helperText('Kosongkan untuk semua pengguna.')),
            F::text('params.tujuan', 'Tujuan (email/nomor)')->form()->tune(fn ($c) => $c->visible(fn (Get $get) => in_array($get('action'), ['email', 'whatsapp'], true))->helperText('Kosongkan untuk memakai kontak pelanggannya.')),
            F::num('params.hari', 'Tenggat (hari)')->form()->tune(fn ($c) => $c->visible(fn (Get $get) => in_array($get('action'), ['aktivitas', 'tugas'], true))),
            F::text('params.kolom', 'Kolom yang diisi')->form()->tune(fn ($c) => $c->visible(fn (Get $get) => $get('action') === 'isi_kolom')),
            F::text('params.nilai', 'Diisi dengan')->form()->tune(fn ($c) => $c->visible(fn (Get $get) => $get('action') === 'isi_kolom')),
            F::num('run_count', 'Berjalan')->list(),
            F::datetime('last_run_at', 'Terakhir')->list(),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAutomation::route('/'),
        ];
    }
}
