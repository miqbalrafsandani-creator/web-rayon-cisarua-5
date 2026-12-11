<?php

namespace Tests\Feature;

use App\Models\DutyExecution;
use App\Models\DutySchedule;
use App\Models\Rayon;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DeletedStudentDutyVisibilityTest extends TestCase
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

    private function makeDuty(Rayon $rayon, string $type, string $day, string $date, Student $student): DutySchedule
    {
        return DutySchedule::create([
            'rayon_id' => $rayon->id,
            'student_id' => $student->id,
            'type' => $type,
            'day' => $day,
            'duty_date' => $date,
            'rombel' => $student->rombel,
            'members' => $student->full_name,
            'is_active' => true,
        ]);
    }

    public function test_deleted_student_disappears_from_duty_pages_without_removing_other_schedules(): void
    {
        $rayonA = $this->makeRayon('Rayon Uji A', 'uji-a');
        $rayonB = $this->makeRayon('Rayon Uji B', 'uji-b');
        $admin = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayonA->id]);

        $deleted = $this->makeStudent($rayonA, '900001', 'Siswa Akan Dihapus');
        $retained = $this->makeStudent($rayonA, '900002', 'Siswa Tetap Ada');
        $otherRayon = $this->makeStudent($rayonB, '900003', 'Siswa Rayon Lain');

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $day = $monday->locale('id')->dayName;
        $date = $monday->toDateString();

        $deletedRayonDuty = $this->makeDuty($rayonA, 'rayon', $day, $date, $deleted);
        $deletedToiletDuty = $this->makeDuty($rayonA, 'toilet', $day, $date, $deleted);
        $retainedRayonDuty = $this->makeDuty($rayonA, 'rayon', $day, $date, $retained);
        $retainedToiletDuty = $this->makeDuty($rayonA, 'toilet', $day, $date, $retained);
        $otherRayonDuty = $this->makeDuty($rayonB, 'rayon', $day, $date, $otherRayon);

        $manualDuty = DutySchedule::create([
            'rayon_id' => $rayonA->id,
            'type' => 'rayon',
            'day' => $day,
            'duty_date' => $date,
            'rombel' => 'PPLG XI-2',
            'members' => 'Petugas Manual',
            'is_active' => true,
        ]);

        $deletedExecution = DutyExecution::create([
            'siswa_id' => $deleted->id,
            'duty_schedule_id' => $deletedRayonDuty->id,
            'type' => 'rayon',
            'execution_date' => $date,
            'status' => 'Sudah Piket',
            'recorded_by' => $admin->id,
        ]);

        $retainedExecution = DutyExecution::create([
            'siswa_id' => $retained->id,
            'duty_schedule_id' => $retainedRayonDuty->id,
            'type' => 'rayon',
            'execution_date' => $date,
            'status' => 'Sudah Piket',
            'recorded_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->delete("/students/{$deleted->id}")
            ->assertRedirect('/students');

        $this->assertDatabaseMissing('students', ['id' => $deleted->id]);
        $this->assertDatabaseMissing('duty_schedules', ['id' => $deletedRayonDuty->id]);
        $this->assertDatabaseMissing('duty_schedules', ['id' => $deletedToiletDuty->id]);
        $this->assertDatabaseMissing('duty_executions', ['id' => $deletedExecution->id]);

        $this->assertDatabaseHas('duty_schedules', ['id' => $retainedRayonDuty->id]);
        $this->assertDatabaseHas('duty_schedules', ['id' => $retainedToiletDuty->id]);
        $this->assertDatabaseHas('duty_schedules', ['id' => $manualDuty->id]);
        $this->assertDatabaseHas('duty_schedules', ['id' => $otherRayonDuty->id]);
        $this->assertDatabaseHas('duty_executions', ['id' => $retainedExecution->id]);

        $this->actingAs($admin)
            ->get('/piket-rayon?day=semua')
            ->assertOk()
            ->assertDontSee($deleted->full_name)
            ->assertSee($retained->full_name)
            ->assertSee('Petugas Manual');

        $this->actingAs($admin)
            ->get('/piket-toilet?day=semua')
            ->assertOk()
            ->assertDontSee($deleted->full_name)
            ->assertSee($retained->full_name);

        $this->actingAs($admin)
            ->get('/piket-rayon/riwayat?date='.$date)
            ->assertOk()
            ->assertDontSee($deleted->full_name)
            ->assertSee($retained->full_name);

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

    public function test_legacy_orphan_schedule_matching_deleted_student_is_cleaned_up_only_in_that_rayon(): void
    {
        $rayonA = $this->makeRayon('Rayon Uji A', 'uji-a');
        $rayonB = $this->makeRayon('Rayon Uji B', 'uji-b');
        $admin = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayonA->id]);

        $student = $this->makeStudent($rayonA, '900010', 'Siswa Legacy');
        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $date = $monday->toDateString();

        $orphanInRayonA = DutySchedule::create([
            'rayon_id' => $rayonA->id,
            'student_id' => null,
            'type' => 'rayon',
            'day' => $monday->locale('id')->dayName,
            'duty_date' => $date,
            'rombel' => $student->rombel,
            'members' => $student->full_name,
            'is_active' => true,
        ]);

        $orphanInRayonB = DutySchedule::create([
            'rayon_id' => $rayonB->id,
            'student_id' => null,
            'type' => 'rayon',
            'day' => $monday->locale('id')->dayName,
            'duty_date' => $date,
            'rombel' => $student->rombel,
            'members' => $student->full_name,
            'is_active' => true,
        ]);

        $unrelatedManualDuty = DutySchedule::create([
            'rayon_id' => $rayonA->id,
            'student_id' => null,
            'type' => 'rayon',
            'day' => $monday->locale('id')->dayName,
            'duty_date' => $date,
            'rombel' => 'PPLG XI-2',
            'members' => 'Petugas Manual',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->delete("/students/{$student->id}")
            ->assertRedirect('/students');

        $this->assertDatabaseMissing('duty_schedules', ['id' => $orphanInRayonA->id]);
        $this->assertDatabaseHas('duty_schedules', ['id' => $orphanInRayonB->id]);
        $this->assertDatabaseHas('duty_schedules', ['id' => $unrelatedManualDuty->id]);
    }
}
