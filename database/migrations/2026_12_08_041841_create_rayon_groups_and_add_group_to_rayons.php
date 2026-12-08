<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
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

    public function down(): void
    {
        Schema::table('rayons', function (Blueprint $table) {
            $table->dropForeign(['rayon_group_id']);
            $table->dropColumn('rayon_group_id');
        });

        Schema::dropIfExists('rayon_groups');
    }
};
