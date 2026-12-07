<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kode rayon bawaan yang menjadi pemilik seluruh data lama.
     */
    private const DEFAULT_RAYON_CODE = 'cisarua-5';

    /**
     * Tabel operasional pemilik langsung data per rayon.
     *
     * @var array<int, string>
     */
    private const TABLES = ['students', 'users', 'schedules', 'events', 'duty_schedules'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('rayon_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('rayons')
                    ->restrictOnDelete();
            });
        }

        $this->backfillRayonIds();
    }

    /**
     * Isi rayon_id data lama dengan Rayon Cisarua 5.
     *
     * Kolom sengaja nullable pada tahap ini (expand): pembuatan data baru
     * oleh kode aplikasi akan mulai mengisi rayon_id pada tahap berikutnya,
     * dan constraint NOT NULL menyusul setelahnya (contract). Pengguna
     * siswa yang belum terhubung ke data siswa dibiarkan NULL untuk
     * diputuskan manual, bukan ditebak.
     */
    private function backfillRayonIds(): void
    {
        $defaultRayonId = DB::table('rayons')
            ->where('code', self::DEFAULT_RAYON_CODE)
            ->value('id');

        if ($defaultRayonId === null) {
            throw new RuntimeException('Rayon bawaan cisarua-5 tidak ditemukan; backfill dibatalkan.');
        }

        foreach (['students', 'schedules', 'events', 'duty_schedules'] as $table) {
            DB::table($table)
                ->whereNull('rayon_id')
                ->update(['rayon_id' => $defaultRayonId]);
        }

        DB::table('users')
            ->where('role', 'admin')
            ->whereNull('rayon_id')
            ->update(['rayon_id' => $defaultRayonId]);

        DB::table('users')
            ->whereNotNull('siswa_id')
            ->whereNull('rayon_id')
            ->get(['id', 'siswa_id'])
            ->each(function ($user) {
                $rayonId = DB::table('students')->where('id', $user->siswa_id)->value('rayon_id');

                if ($rayonId !== null) {
                    DB::table('users')->where('id', $user->id)->update(['rayon_id' => $rayonId]);
                }
            });

        DB::table('students')
            ->whereNotNull('user_id')
            ->whereNotNull('rayon_id')
            ->get(['user_id', 'rayon_id'])
            ->each(function ($student) {
                DB::table('users')
                    ->where('id', $student->user_id)
                    ->whereNull('rayon_id')
                    ->update(['rayon_id' => $student->rayon_id]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['rayon_id']);
            });
        }

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('rayon_id');
            });
        }
    }
};
