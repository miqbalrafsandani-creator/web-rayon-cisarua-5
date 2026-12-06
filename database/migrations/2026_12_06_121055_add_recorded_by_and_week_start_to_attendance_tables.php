<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('student_attendances', function (Blueprint $table) {
            $table->foreignId('recorded_by')->nullable()->after('notes')->constrained('users')->nullOnDelete();
            $table->date('week_start')->nullable()->after('attendance_date');
            $table->index(['week_start']);
        });

        foreach (DB::table('student_attendances')->get() as $row) {
            DB::table('student_attendances')
                ->where('id', $row->id)
                ->update([
                    'week_start' => Carbon::parse($row->attendance_date)
                        ->startOfWeek(Carbon::MONDAY)
                        ->toDateString(),
                ]);
        }

        Schema::table('duty_executions', function (Blueprint $table) {
            $table->foreignId('recorded_by')->nullable()->after('notes')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_attendances', function (Blueprint $table) {
            $table->dropIndex(['week_start']);
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropColumn('week_start');
        });

        Schema::table('duty_executions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recorded_by');
        });
    }
};
