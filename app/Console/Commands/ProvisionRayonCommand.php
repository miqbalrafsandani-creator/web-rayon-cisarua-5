<?php

namespace App\Console\Commands;

use App\Models\Rayon;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Provisioning teknis (server-side) untuk membuat rayon baru beserta akun
 * Admin rayon pertamanya, atau memasangkan akun Admin pada rayon yang sudah
 * ada tetapi belum memiliki Admin aktif. Tidak ada role selain `admin` dan
 * `student` yang dibuat oleh command ini.
 */
#[Signature('app:provision-rayon {--existing-rayon-id= : ID rayon yang sudah ada} {--rayon-name= : Nama rayon baru} {--rayon-code= : Kode rayon baru} {--admin-name= : Nama Admin rayon} {--admin-email= : Email Admin rayon} {--admin-username= : Username Admin rayon}')]
#[Description('Provision a rayon and its Admin account (technical, server-side only)')]
class ProvisionRayonCommand extends Command
{
    public function handle(): int
    {
        $existingRayonId = $this->option('existing-rayon-id');
        $rayonName = $this->option('rayon-name');

        if ($existingRayonId === null && $rayonName === null) {
            $existingRayonId = trim((string) $this->ask('ID rayon yang sudah ada (kosongkan untuk membuat rayon baru)'));
            $existingRayonId = $existingRayonId === '' ? null : $existingRayonId;
        }

        if ($existingRayonId === null) {
            $rayonName = trim((string) ($rayonName ?? $this->ask('Nama rayon baru')));
            $rayonCode = trim((string) ($this->option('rayon-code') ?? $this->ask('Kode rayon baru (huruf kecil, angka, dan strip)')));

            if ($rayonName === '') {
                $this->error('Nama rayon wajib diisi.');

                return self::FAILURE;
            }

            if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $rayonCode)) {
                $this->error('Kode rayon tidak valid. Gunakan huruf kecil, angka, dan strip.');

                return self::FAILURE;
            }

            if (Rayon::query()->where('code', $rayonCode)->exists()) {
                $this->error('Kode rayon sudah digunakan.');

                return self::FAILURE;
            }
        } else {
            $rayonCode = null;

            if (! is_numeric($existingRayonId) || Rayon::query()->whereKey((int) $existingRayonId)->doesntExist()) {
                $this->error('Rayon yang dipilih tidak ditemukan.');

                return self::FAILURE;
            }
        }

        $adminName = trim((string) ($this->option('admin-name') ?? $this->ask('Nama Admin rayon')));
        $email = trim((string) ($this->option('admin-email') ?? $this->ask('Email Admin rayon')));
        $username = trim((string) ($this->option('admin-username') ?? $this->ask('Username Admin rayon')));
        $password = (string) $this->secret('Password Admin');
        $confirmation = (string) $this->secret('Konfirmasi password');

        /** @var Validator $validator */
        $validator = validator([
            'admin_name' => $adminName,
            'email' => $email,
            'username' => $username,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'admin_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'username' => ['required', 'string', 'max:255', Rule::unique('users', 'username')],
            'password' => ['required', 'string', 'min:8', 'same:password_confirmation'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        try {
            $result = DB::transaction(function () use ($existingRayonId, $rayonName, $rayonCode, $adminName, $email, $username, $password) {
                $rayon = $existingRayonId !== null
                    ? Rayon::query()->whereKey((int) $existingRayonId)->lockForUpdate()->first()
                    : Rayon::create([
                        'name' => $rayonName,
                        'code' => $rayonCode,
                        'description' => null,
                        'is_active' => true,
                    ]);

                $hasActiveAdmin = User::query()
                    ->where('role', 'admin')
                    ->where('rayon_id', $rayon->id)
                    ->where('account_status', 'Aktif')
                    ->lockForUpdate()
                    ->exists();

                if ($hasActiveAdmin
                    || User::query()->where('email', $email)->exists()
                    || User::query()->where('username', $username)->exists()) {
                    throw ValidationException::withMessages([
                        'provisioning' => 'Rayon sudah memiliki Admin aktif atau email/username sudah digunakan.',
                    ]);
                }

                $admin = User::create([
                    'name' => $adminName,
                    'email' => $email,
                    'username' => $username,
                    'password' => Hash::make($password),
                    'rayon_id' => $rayon->id,
                    'account_status' => 'Aktif',
                    'must_change_password' => true,
                ]);
                $admin->forceFill(['role' => 'admin'])->save();

                return [$rayon, $admin];
            });
        } catch (ValidationException) {
            $this->error('Provisioning tidak dijalankan: rayon sudah memiliki Admin aktif atau email/username sudah digunakan.');

            return self::FAILURE;
        }

        [$rayon, $admin] = $result;

        $this->info('Rayon dan Admin rayon berhasil dibuat.');
        $this->info('Rayon: '.$rayon->name.' ('.$rayon->code.')');
        $this->info('Email Admin: '.$admin->email);

        return self::SUCCESS;
    }
}
