<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

#[Signature('app:create-super-admin')]
#[Description('Provision the first Super Admin account (controlled, server-side only)')]
class CreateSuperAdminCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (User::query()->where('role', 'super_admin')->exists()) {
            $this->error('Super Admin sudah ada. Provisioning tidak dijalankan.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nama Super Admin'));
        $email = trim((string) $this->ask('Email'));
        $username = trim((string) $this->ask('Username'));
        $password = (string) $this->secret('Password');
        $confirmation = (string) $this->secret('Konfirmasi password');

        if ($name === '') {
            $this->error('Nama wajib diisi.');

            return self::FAILURE;
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Email tidak valid.');

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('Email sudah digunakan.');

            return self::FAILURE;
        }

        if ($username === '') {
            $this->error('Username wajib diisi.');

            return self::FAILURE;
        }

        if (User::query()->where('username', $username)->exists()) {
            $this->error('Username sudah digunakan.');

            return self::FAILURE;
        }

        if (strlen($password) < 8) {
            $this->error('Password minimal 8 karakter.');

            return self::FAILURE;
        }

        if ($password !== $confirmation) {
            $this->error('Konfirmasi password tidak sama.');

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($name, $email, $username, $password) {
            if (User::query()->where('role', 'super_admin')->lockForUpdate()->exists()) {
                return null;
            }

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'username' => $username,
                'password' => Hash::make($password),
                'rayon_id' => null,
                'account_status' => 'Aktif',
                'must_change_password' => true,
            ]);
            $user->forceFill(['role' => 'super_admin'])->save();

            return $user;
        });

        if ($user === null) {
            $this->error('Super Admin sudah ada. Provisioning tidak dijalankan.');

            return self::FAILURE;
        }

        $this->info('Super Admin berhasil dibuat.');
        $this->info('Email: '.$user->email);

        return self::SUCCESS;
    }
}
