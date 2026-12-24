<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CompanySetup;
use Illuminate\Console\Command;

class ErpPasang extends Command
{
    protected $signature = 'erp:pasang {--nama= : Nama Anda} {--email= : Email untuk masuk} {--sandi= : Kata sandi, minimal 8 huruf} {--perusahaan= : Nama perusahaan}';

    protected $description = 'Siapkan database, akun pemilik, dan perusahaan pertama';

    public function handle(): int
    {
        $this->call('migrate', ['--force' => true]);
        if (! file_exists(public_path('storage'))) {
            $this->call('storage:link');
        }
        if (User::exists()) {
            $this->info('Sudah pernah dipasang. Database sudah diperbarui.');

            return self::SUCCESS;
        }
        $name = $this->option('nama') ?: $this->ask('Nama Anda');
        $email = $this->option('email') ?: $this->ask('Email untuk masuk');
        $password = $this->option('sandi') ?: $this->secret('Kata sandi (minimal 8 huruf)');
        $company = $this->option('perusahaan') ?: $this->ask('Nama perusahaan');
        if (! $name || ! $company || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) $password) < 8) {
            $this->error('Nama, email yang benar, kata sandi minimal 8 huruf, dan nama perusahaan wajib diisi.');

            return self::FAILURE;
        }
        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'is_active' => true]);
        $user->forceFill(['is_super' => true, 'email_verified_at' => now()])->save();
        CompanySetup::create(['name' => $company], $user);
        $this->info('Selesai. Masuk di '.url('/app').' dengan '.$email.'.');

        return self::SUCCESS;
    }
}
