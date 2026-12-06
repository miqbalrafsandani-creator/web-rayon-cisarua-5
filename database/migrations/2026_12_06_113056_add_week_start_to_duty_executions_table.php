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
        Schema::table('duty_executions', function (Blueprint $table) {
            $table->date('week_start')->nullable()->after('execution_date');
            $table->index(['type', 'week_start']);
        });

        foreach (DB::table('duty_executions')->get() as $row) {
            DB::table('duty_executions')
                ->where('id', $row->id)
                ->update([
                    'week_start' => Carbon::parse($row->execution_date)
                        ->startOfWeek(Carbon::MONDAY)
                        ->toDateString(),
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('duty_executions', function (Blueprint $table) {
            $table->dropIndex(['type', 'week_start']);
            $table->dropColumn('week_start');
        });
    }
};
