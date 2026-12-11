<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hapus pencatatan riwayat unduhan dan tegakkan aturan satu Admin aktif
     * untuk satu rayon melalui users.rayon_id.
     *
     * Akun dengan role lama (super_admin/central_admin) sengaja tidak diubah
     * atau dihapus oleh migration ini; akun tersebut ditolak oleh aplikasi
     * dan harus ditangani secara manual oleh pengelola teknis sebelum
     * provisioning rayon terkait.
     */
    public function up(): void
    {
        Schema::dropIfExists('downloads');

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE users ADD COLUMN admin_rayon_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN role = 'admin' AND account_status = 'Aktif' THEN rayon_id ELSE NULL END) STORED");
            DB::statement('CREATE UNIQUE INDEX users_one_active_admin_per_rayon ON users (admin_rayon_id)');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_admin_rayon_required CHECK (role <> 'admin' OR rayon_id IS NOT NULL)");
        } elseif ($driver === 'sqlite') {
            DB::statement("ALTER TABLE users ADD COLUMN admin_rayon_id INTEGER GENERATED ALWAYS AS (CASE WHEN role = 'admin' AND account_status = 'Aktif' THEN rayon_id ELSE NULL END) STORED");
            DB::statement('CREATE UNIQUE INDEX users_one_active_admin_per_rayon ON users (admin_rayon_id)');
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE users DROP CHECK users_admin_rayon_required');
            DB::statement('ALTER TABLE users DROP INDEX users_one_active_admin_per_rayon');
            DB::statement('ALTER TABLE users DROP COLUMN admin_rayon_id');
        } elseif ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS users_one_active_admin_per_rayon');
            DB::statement('ALTER TABLE users DROP COLUMN admin_rayon_id');
        }

        Schema::create('downloads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('downloadable');
            $table->timestamps();

            $table->unique(['user_id', 'downloadable_type', 'downloadable_id']);
        });
    }
};
