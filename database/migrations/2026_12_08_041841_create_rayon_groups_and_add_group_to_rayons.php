<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kelompok rayon hanya lapisan pengorganisasian navigasi: tabel baru
     * rayon_groups dan kolom nullable rayon_group_id pada rayons.
     * Semua relasi operasional tetap memakai rayon_id yang sebenarnya;
     * rollback hanya melepas kolom kelompok dan tabel kelompok, tidak
     * menyentuh data rayon mana pun.
     */
    public function up(): void
    {
        Schema::create('rayon_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::table('rayons', function (Blueprint $table) {
            $table->foreignId('rayon_group_id')
                ->nullable()
                ->after('code')
                ->constrained('rayon_groups')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rayons', function (Blueprint $table) {
            $table->dropForeign(['rayon_group_id']);
            $table->dropColumn('rayon_group_id');
        });

        Schema::dropIfExists('rayon_groups');
    }
};
