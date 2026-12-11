<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duty_schedules', function (Blueprint $table) {
            $table->string('duty_task', 20)->nullable()->after('notes');
        });

        // Preserve legacy rows whose free-text note already is a valid task.
        foreach (['Pel', 'Sapu', 'Kaca'] as $task) {
            DB::table('duty_schedules')
                ->where('duty_task', null)
                ->where('notes', $task)
                ->update(['duty_task' => $task]);
        }
    }

    public function down(): void
    {
        Schema::table('duty_schedules', function (Blueprint $table) {
            $table->dropColumn('duty_task');
        });
    }
};
