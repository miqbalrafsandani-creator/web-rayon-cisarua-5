<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan unique constraint pada nama rayon yang dinormalisasi
     * (lowercase, trim, dan spasi berlebih diciutkan) melalui kolom generated,
     * mengikuti pola migration admin_rayon_id. Data rayon lama tidak diubah;
     * kolom ini murni turunan dari kolom name.
     *
     * REPLACE dijalankan berulang agar rentetan spasi yang panjang ikut diciutkan.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        $expression = "LOWER(TRIM(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(name, '  ', ' '), '  ', ' '), '  ', ' '), '  ', ' '), '  ', ' ')))";

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE rayons ADD COLUMN rayon_name_normalized VARCHAR(255) GENERATED ALWAYS AS ({$expression}) STORED");
            DB::statement('CREATE UNIQUE INDEX rayons_rayon_name_normalized_unique ON rayons (rayon_name_normalized)');
        } elseif ($driver === 'sqlite') {
            // SQLite tidak mengizinkan penambahan kolom STORED ke tabel yang sudah
            // berisi data; VIRTUAL tetap dapat diberi unique index.
            DB::statement("ALTER TABLE rayons ADD COLUMN rayon_name_normalized VARCHAR(255) GENERATED ALWAYS AS ({$expression}) VIRTUAL");
            DB::statement('CREATE UNIQUE INDEX rayons_rayon_name_normalized_unique ON rayons (rayon_name_normalized)');
        } elseif (Schema::hasTable('rayons')) {
            Schema::table('rayons', function ($table): void {
                $table->unique('name', 'rayons_rayon_name_normalized_unique');
            });
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE rayons DROP INDEX rayons_rayon_name_normalized_unique');
            DB::statement('ALTER TABLE rayons DROP COLUMN rayon_name_normalized');
        } elseif ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS rayons_rayon_name_normalized_unique');
            DB::statement('ALTER TABLE rayons DROP COLUMN rayon_name_normalized');
        } elseif (Schema::hasTable('rayons')) {
            Schema::table('rayons', function ($table): void {
                $table->dropUnique('rayons_rayon_name_normalized_unique');
            });
        }
    }
};
