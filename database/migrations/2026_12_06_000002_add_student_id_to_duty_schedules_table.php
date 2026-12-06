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
        Schema::table('duty_schedules', function (Blueprint $table) {
            $table->foreignId('student_id')->nullable()->after('id')->constrained('students')->nullOnDelete();
            $table->text('notes')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('duty_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('student_id');
            $table->string('notes')->nullable()->change();
        });
    }
};
