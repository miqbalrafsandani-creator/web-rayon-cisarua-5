<?php

namespace Tests\Feature;

use App\Models\DutyExecution;
use App\Models\DutySchedule;
use App\Models\Rayon;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StudentDeletionLinkedAccountTest extends TestCase
{
    use RefreshDatabase;

    private function makeRayon(string $name, string $code): Rayon
    {
        return Rayon::create([
            'name' => $name,
            'code' => $code,
            'is_active' => true,
        ]);
    }

    private function makeStudent(Rayon $rayon, string $nis, string $fullName): Student
    {
        return Student::create([
            'rayon_id' => $rayon->id,
            'nis' => $nis,
            'full_name' => $fullName,
            'class_level' => 'XI',
            'major' => 'PPLG',
            'rombel' => 'PPLG XI-1',
        ]);
    }

    private function makeStudentAccount(Student $student, string $email, string $link): User
    {
        $account = User::factory()->create([
            'role' => 'student',
            'rayon_id' => $student->rayon_id,
            'email' => $email,
            'siswa_id' => $link === 'user_id' ? null : $student->id,
        ]);

        if ($link !== 'siswa_id') {
            $student->update(['user_id' => $account->id]);
        }

        return $account;
    }

    private function makeDuty(Rayon $rayon, string $type, Student $student): DutySchedule
    {
        $date = Carbon::now()->startOfWeek(Carbon::MONDAY);

        return DutySchedule::create([
            'rayon_id' => $rayon->id,
            'student_id' => $student->id,
            'type' => $type,
            'day' => $date->locale('id')->dayName,
            'duty_date' => $date->toDateString(),
            'rombel' => $student->rombel,
            'members' => $student->full_name,
            'is_active' => true,
        ]);
    }

    public function test_deleting_student_removes_only_their_linked_login_account(): void
    {
        $rayon = $this->makeRayon('Rayon Hapus Siswa', 'hapus-siswa');
        $admin = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayon->id]);

        $retained = $this->makeStudent($rayon, '920001', 'Siswa Tetap Memiliki Akun');
        $retainedAccount = $this->makeStudentAccount($retained, 'tetap@contoh.test', 'both');

        $victimBoth = $this->makeStudent($rayon, '920002', 'Siswa Akun Lengkap');
        $victimBothAccount = $this->makeStudentAccount($victimBoth, 'lengkap@contoh.test', 'both');

        $victimUserIdOnly = $this->makeStudent($rayon, '920003', 'Siswa Akun User Id Saja');
        $victimUserIdAccount = $this->makeStudentAccount($victimUserIdOnly, 'userid@contoh.test', 'user_id');

        $victimSiswaIdOnly = $this->makeStudent($rayon, '920004', 'Siswa Akun Siswa Id Saja');
        $victimSiswaIdAccount = $this->makeStudentAccount($victimSiswaIdOnly, 'siswaid@contoh.test', 'siswa_id');

        $victimNoAccount = $this->makeStudent($rayon, '920005', 'Siswa Tanpa Akun');

        $victimRayonDuty = $this->makeDuty($rayon, 'rayon', $victimBoth);
        $victimToiletDuty = $this->makeDuty($rayon, 'toilet', $victimBoth);
        $retainedDuty = $this->makeDuty($rayon, 'rayon', $retained);

        $date = Carbon::now()->startOfWeek(Carbon::MONDAY)->toDateString();

        $victimExecution = DutyExecution::create([
            'siswa_id' => $victimBoth->id,
            'duty_schedule_id' => $victimRayonDuty->id,
            'type' => 'rayon',
            'execution_date' => $date,
            'status' => 'Sudah Piket',
            'recorded_by' => $admin->id,
        ]);

        $executionRecordedByVictim = DutyExecution::create([
            'siswa_id' => $retained->id,
            'duty_schedule_id' => $retainedDuty->id,
            'type' => 'rayon',
            'execution_date' => $date,
            'status' => 'Sudah Piket',
            'recorded_by' => $victimBothAccount->id,
        ]);

        foreach ([$victimBoth, $victimUserIdOnly, $victimSiswaIdOnly, $victimNoAccount] as $victim) {
            $this->actingAs($admin)
                ->delete("/students/{$victim->id}")
                ->assertRedirect('/students');
        }

        $this->assertDatabaseMissing('students', ['id' => $victimBoth->id]);
        $this->assertDatabaseMissing('students', ['id' => $victimUserIdOnly->id]);
        $this->assertDatabaseMissing('students', ['id' => $victimSiswaIdOnly->id]);
        $this->assertDatabaseMissing('students', ['id' => $victimNoAccount->id]);

        $this->assertDatabaseMissing('users', ['id' => $victimBothAccount->id]);
        $this->assertDatabaseMissing('users', ['id' => $victimUserIdAccount->id]);
        $this->assertDatabaseMissing('users', ['id' => $victimSiswaIdAccount->id]);

        $this->assertDatabaseHas('students', ['id' => $retained->id, 'user_id' => $retainedAccount->id]);
        $this->assertDatabaseHas('users', ['id' => $retainedAccount->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        $this->assertDatabaseMissing('duty_schedules', ['id' => $victimRayonDuty->id]);
        $this->assertDatabaseMissing('duty_schedules', ['id' => $victimToiletDuty->id]);
        $this->assertDatabaseMissing('duty_executions', ['id' => $victimExecution->id]);
        $this->assertDatabaseHas('duty_schedules', ['id' => $retainedDuty->id]);
        $this->assertDatabaseHas('duty_executions', [
            'id' => $executionRecordedByVictim->id,
            'siswa_id' => $retained->id,
            'recorded_by' => null,
        ]);

        $this->assertDatabaseMissing('users', ['email' => 'lengkap@contoh.test']);
        $this->assertDatabaseMissing('users', ['email' => 'userid@contoh.test']);
        $this->assertDatabaseMissing('users', ['email' => 'siswaid@contoh.test']);
        $this->assertDatabaseHas('users', ['email' => 'tetap@contoh.test']);

        $this->actingAs($admin)
            ->get('/piket-rayon?day=semua')
            ->assertOk()
            ->assertDontSee($victimBoth->full_name)
            ->assertSee($retained->full_name);

        $this->actingAs($admin)
            ->get('/piket-toilet?day=semua')
            ->assertOk()
            ->assertDontSee($victimBoth->full_name);

        $this->actingAs($admin)
            ->post('/duty-executions/by-student', [
                'student_id' => $retained->id,
                'type' => 'rayon',
                'execution_date' => $date,
                'status' => 'Izin',
            ])
            ->assertRedirect(route('duties.rayon', ['date' => $date]));

        $this->assertDatabaseHas('duty_executions', [
            'siswa_id' => $retained->id,
            'type' => 'rayon',
            'status' => 'Izin',
        ]);
    }

    public function test_deleting_student_is_aborted_when_linked_account_is_not_a_student(): void
    {
        $rayon = $this->makeRayon('Rayon Hapus Siswa', 'hapus-siswa');
        $admin = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayon->id]);

        $scenarios = [
            ['role' => 'super_admin', 'link' => 'user_id', 'nis' => '920011'],
            ['role' => 'central_admin', 'link' => 'siswa_id', 'nis' => '920012'],
            ['role' => 'admin', 'link' => 'both', 'nis' => '920013'],
        ];

        foreach ($scenarios as $scenario) {
            $student = $this->makeStudent($rayon, $scenario['nis'], 'Siswa Relasi '.$scenario['role']);
            $duty = $this->makeDuty($rayon, 'rayon', $student);

            $account = User::factory()->create([
                'role' => $scenario['role'],
                'rayon_id' => $scenario['role'] === 'admin' ? $rayon->id : null,
                'account_status' => $scenario['role'] === 'admin' ? 'Dinonaktifkan' : 'Aktif',
                'email' => $scenario['role'].'-tertaut@contoh.test',
                'siswa_id' => $scenario['link'] === 'user_id' ? null : $student->id,
            ]);

            if ($scenario['link'] !== 'siswa_id') {
                $student->update(['user_id' => $account->id]);
            }

            $this->actingAs($admin)
                ->from('/students')
                ->delete("/students/{$student->id}")
                ->assertRedirect('/students')
                ->assertSessionHasErrors('akun');

            $this->assertDatabaseHas('students', ['id' => $student->id]);
            $this->assertDatabaseHas('users', ['id' => $account->id, 'role' => $scenario['role']]);
            $this->assertDatabaseHas('duty_schedules', ['id' => $duty->id]);
        }
    }

    public function test_deleting_student_is_aborted_when_linked_account_points_to_another_student(): void
    {
        $rayon = $this->makeRayon('Rayon Hapus Siswa', 'hapus-siswa');
        $admin = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayon->id]);

        $student = $this->makeStudent($rayon, '920021', 'Siswa Relasi Silang');
        $otherStudent = $this->makeStudent($rayon, '920022', 'Siswa Pemilik Akun Sebenarnya');

        $account = User::factory()->create([
            'role' => 'student',
            'rayon_id' => $rayon->id,
            'email' => 'silang@contoh.test',
            'siswa_id' => $otherStudent->id,
        ]);
        $student->update(['user_id' => $account->id]);

        $this->actingAs($admin)
            ->from('/students')
            ->delete("/students/{$student->id}")
            ->assertRedirect('/students')
            ->assertSessionHasErrors('akun');

        $this->assertDatabaseHas('students', ['id' => $student->id]);
        $this->assertDatabaseHas('students', ['id' => $otherStudent->id]);
        $this->assertDatabaseHas('users', ['id' => $account->id, 'siswa_id' => $otherStudent->id]);
    }

    public function test_deleting_student_is_aborted_when_linked_account_still_owns_a_schedule(): void
    {
        $rayon = $this->makeRayon('Rayon Hapus Siswa', 'hapus-siswa');
        $admin = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayon->id]);

        $student = $this->makeStudent($rayon, '920031', 'Siswa Pemilik Jadwal');
        $account = $this->makeStudentAccount($student, 'pemilik-jadwal@contoh.test', 'both');

        $schedule = Schedule::create([
            'rayon_id' => $rayon->id,
            'rombel' => 'PPLG XI-1',
            'title' => 'Jadwal Siswa',
            'file_path' => 'schedules/jadwal-siswa.pdf',
            'file_name' => 'jadwal-siswa.pdf',
            'uploaded_by' => $account->id,
        ]);

        $this->actingAs($admin)
            ->from('/students')
            ->delete("/students/{$student->id}")
            ->assertRedirect('/students')
            ->assertSessionHasErrors('akun');

        $this->assertDatabaseHas('students', ['id' => $student->id]);
        $this->assertDatabaseHas('users', ['id' => $account->id]);
        $this->assertDatabaseHas('schedules', ['id' => $schedule->id]);
    }
}
