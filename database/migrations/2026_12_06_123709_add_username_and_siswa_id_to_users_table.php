<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('nis');
            $table->foreignId('siswa_id')->nullable()->after('id')->constrained('students')->nullOnDelete();
            $table->unique('siswa_id');
            $table->string('account_status')->default('Aktif');
            $table->boolean('must_change_password')->default(false);
        });

        foreach (DB::table('users')->get() as $user) {
            $username = $user->nis ?: strtok((string) $user->email, '@');

            DB::table('users')
                ->where('id', $user->id)
                ->update([
                    'username' => $username,
                    'siswa_id' => DB::table('students')->where('user_id', $user->id)->value('id'),
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['siswa_id']);
            $table->dropConstrainedForeignId('siswa_id');
            $table->dropColumn(['username', 'account_status', 'must_change_password']);
        });
    }
};
