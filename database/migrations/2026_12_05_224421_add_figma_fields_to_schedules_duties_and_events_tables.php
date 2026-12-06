<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->string('file_path')->nullable()->change();
            $table->string('file_name')->nullable()->change();
            $table->string('external_url', 2048)->nullable()->after('file_name');
        });

        Schema::table('duty_schedules', function (Blueprint $table) {
            $table->date('duty_date')->nullable()->after('day');
            $table->string('notes')->nullable()->after('members');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->string('location')->nullable()->after('title');
            $table->string('attachment_path')->nullable()->after('banner_path');
            $table->string('attachment_name')->nullable()->after('attachment_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['location', 'attachment_path', 'attachment_name']);
        });

        Schema::table('duty_schedules', function (Blueprint $table) {
            $table->dropColumn(['duty_date', 'notes']);
        });

        Schema::table('schedules', function (Blueprint $table) {
            $table->dropColumn('external_url');
            $table->string('file_path')->nullable(false)->change();
            $table->string('file_name')->nullable(false)->change();
        });
    }
};
