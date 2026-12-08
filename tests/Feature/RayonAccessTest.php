<?php

namespace Tests\Feature;

use App\Models\DutyExecution;
use App\Models\DutySchedule;
use App\Models\Event;
use App\Models\Rayon;
use App\Models\RayonGroup;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\User;
use App\Support\CurrentRayon;
use Database\Seeders\RayonGroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RayonAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function makeWorld(): array
    {
        $rayonA = Rayon::create(['name' => 'Rayon A', 'code' => 'rayon-a', 'is_active' => true]);
        $rayonB = Rayon::create(['name' => 'Rayon B', 'code' => 'rayon-b', 'is_active' => true]);

        $adminA = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayonA->id]);
        $adminB = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayonB->id]);
        $superAdmin = User::factory()->create(['role' => 'super_admin', 'rayon_id' => null]);

        $makeStudent = function (Rayon $rayon, string $nis, string $name, User $admin) {
            $user = User::factory()->create([
                'nis' => $nis,
                'role' => 'student',
                'rayon_id' => $rayon->id,
            ]);
            $student = Student::create([
                'rayon_id' => $rayon->id,
                'user_id' => $user->id,
                'nis' => $nis,
                'full_name' => $name,
                'class_level' => 'XI',
                'rombel' => 'PPLG XI-1',
                'major' => 'PPLG',
            ]);
            $user->update(['siswa_id' => $student->id]);

            $schedule = Schedule::create([
                'rayon_id' => $rayon->id,
                'rombel' => 'PPLG XI-1',
                'title' => 'Jadwal '.$rayon->code,
                'uploaded_by' => $admin->id,
            ]);
            $event = Event::create([
                'rayon_id' => $rayon->id,
                'title' => 'Event '.$rayon->code,
                'description' => 'Event pengujian rayon.',
                'starts_at' => now()->addDay(),
                'created_by' => $admin->id,
                'is_published' => true,
            ]);
            $duty = DutySchedule::create([
                'rayon_id' => $rayon->id,
                'student_id' => $student->id,
                'type' => 'rayon',
                'day' => 'Senin',
                'rombel' => 'PPLG XI-1',
                'members' => $name,
            ]);
            $attendance = StudentAttendance::create([
                'siswa_id' => $student->id,
                'attendance_date' => Carbon::today()->format('Y-m-d'),
                'category' => 'Hadir',
                'recorded_by' => $admin->id,
            ]);
            $execution = DutyExecution::create([
                'siswa_id' => $student->id,
                'duty_schedule_id' => $duty->id,
                'type' => 'rayon',
                'execution_date' => Carbon::today()->format('Y-m-d'),
                'status' => 'Sudah Piket',
                'recorded_by' => $admin->id,
            ]);

            return compact('user', 'student', 'schedule', 'event', 'duty', 'attendance', 'execution');
        };

        $a = $makeStudent($rayonA, '900001', 'Siswa Rayon A', $adminA);
        $b = $makeStudent($rayonB, '900002', 'Siswa Rayon B', $adminB);

        $draftA = Event::create([
            'rayon_id' => $rayonA->id,
            'title' => 'Draft Rayon A',
            'description' => 'Event belum terbit.',
            'starts_at' => now()->addDay(),
            'created_by' => $adminA->id,
            'is_published' => false,
        ]);

        return compact('rayonA', 'rayonB', 'adminA', 'adminB', 'superAdmin', 'a', 'b', 'draftA');
    }

    public function test_for_rayon_scope_isolates_direct_and_derived_models(): void
    {
        $w = $this->makeWorld();

        $this->assertSame([$w['a']['student']->id], Student::query()->forRayon($w['rayonA'])->pluck('id')->all());
        $this->assertSame([$w['b']['student']->id], Student::query()->forRayon($w['rayonB']->id)->pluck('id')->all());

        $this->assertTrue(User::query()->forRayon($w['rayonA'])->find($w['adminA']->id) !== null);
        $this->assertNull(User::query()->forRayon($w['rayonA'])->find($w['adminB']->id));
        $this->assertNull(User::query()->forRayon($w['rayonA'])->find($w['superAdmin']->id));

        $this->assertSame([$w['a']['schedule']->id], Schedule::query()->forRayon($w['rayonA'])->pluck('id')->all());
        $this->assertSame([$w['b']['event']->id], Event::query()->forRayon($w['rayonB'])->pluck('id')->all());
        $this->assertSame([$w['a']['duty']->id], DutySchedule::query()->forRayon($w['rayonA'])->pluck('id')->all());

        $this->assertSame([$w['b']['attendance']->id], StudentAttendance::query()->forRayon($w['rayonB']->id)->pluck('id')->all());
        $this->assertSame([$w['a']['execution']->id], DutyExecution::query()->forRayon($w['rayonA'])->pluck('id')->all());
    }

    public function test_policies_isolate_rayon_admin_and_student_records(): void
    {
        $w = $this->makeWorld();
        $a = $w['a'];
        $b = $w['b'];

        foreach (['student', 'schedule', 'event', 'duty', 'attendance', 'execution'] as $key) {
            $this->assertTrue($w['adminA']->can('view', $a[$key]), "admin A view {$key} A");
            $this->assertTrue($w['adminA']->can('update', $a[$key]), "admin A update {$key} A");
            $this->assertTrue($w['adminA']->can('delete', $a[$key]), "admin A delete {$key} A");
            $this->assertFalse($w['adminA']->can('view', $b[$key]), "admin A view {$key} B");
            $this->assertFalse($w['adminA']->can('update', $b[$key]), "admin A update {$key} B");
            $this->assertFalse($w['adminA']->can('delete', $b[$key]), "admin A delete {$key} B");
        }

        $this->assertTrue($w['adminA']->can('view', $a['user']));
        $this->assertFalse($w['adminA']->can('view', $b['user']));

        $this->assertTrue($a['user']->can('view', $a['student']));
        $this->assertFalse($a['user']->can('view', $b['student']));
        $this->assertFalse($a['user']->can('update', $a['student']));

        $this->assertTrue($a['user']->can('view', $a['schedule']));
        $this->assertFalse($a['user']->can('view', $b['schedule']));
        $this->assertFalse($a['user']->can('update', $a['schedule']));

        $this->assertTrue($a['user']->can('view', $a['event']));
        $this->assertFalse($a['user']->can('view', $b['event']));
        $this->assertFalse($a['user']->can('view', $w['draftA']));

        $this->assertTrue($a['user']->can('view', $a['duty']));
        $this->assertFalse($a['user']->can('view', $b['duty']));

        $this->assertTrue($a['user']->can('view', $a['attendance']));
        $this->assertFalse($a['user']->can('view', $b['attendance']));
        $this->assertFalse($a['user']->can('update', $a['attendance']));

        $this->assertTrue($a['user']->can('view', $a['execution']));
        $this->assertFalse($a['user']->can('view', $b['execution']));
        $this->assertFalse($a['user']->can('update', $a['execution']));

        $this->assertTrue($a['user']->can('view', $a['user']));
        $this->assertFalse($a['user']->can('view', $w['adminA']));
    }

    public function test_dashboard_statistics_are_scoped_to_current_rayon(): void
    {
        $w = $this->makeWorld();

        Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '900003',
            'full_name' => 'Siswa Tambahan A',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $responseA = $this->actingAs($w['adminA'])->get('/dashboard')->assertOk();

        $this->assertSame(2, $responseA->viewData('totalStudents'));
        $this->assertSame(['XI' => 2], $responseA->viewData('classDistribution')->toArray());
        $this->assertSame(['PPLG' => 2], $responseA->viewData('majorDistribution')->toArray());
        $this->assertSame(1, $responseA->viewData('attendanceToday')['Hadir']);
        $this->assertSame(1, $responseA->viewData('attendanceToday')['Belum Diisi']);
        $this->assertSame([$w['a']['event']->id], $responseA->viewData('upcomingEvents')->pluck('id')->all());
        $responseA->assertDontSee($w['b']['event']->title);

        $responseB = $this->actingAs($w['adminB'])->get('/dashboard')->assertOk();

        $this->assertSame(1, $responseB->viewData('totalStudents'));
        $this->assertSame(['XI' => 1], $responseB->viewData('classDistribution')->toArray());
        $this->assertSame(['PPLG' => 1], $responseB->viewData('majorDistribution')->toArray());
        $this->assertSame(1, $responseB->viewData('attendanceToday')['Hadir']);
        $this->assertSame(0, $responseB->viewData('attendanceToday')['Belum Diisi']);
        $this->assertSame([$w['b']['event']->id], $responseB->viewData('upcomingEvents')->pluck('id')->all());

        $responseSuper = $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/dashboard')
            ->assertOk();

        $this->assertTrue($responseSuper->viewData('isGlobalDashboard'));
        $this->assertSame(3, $responseSuper->viewData('totalStudents'));
        $this->assertSame(2, $responseSuper->viewData('attendanceToday')['Hadir']);
        $this->assertSame(1, $responseSuper->viewData('attendanceToday')['Belum Diisi']);
        $this->assertSame([$w['a']['event']->id, $w['b']['event']->id], $responseSuper->viewData('upcomingEvents')->pluck('id')->all());
        $this->assertSame($w['rayonB']->id, app(CurrentRayon::class)->id());

        $responseStudent = $this->actingAs($w['a']['user'])->get('/dashboard')->assertOk();

        $this->assertSame(2, $responseStudent->viewData('totalStudents'));
        $this->assertSame([$w['a']['event']->id], $responseStudent->viewData('upcomingEvents')->pluck('id')->all());
    }

    public function test_global_dashboard_aggregates_require_global_operator(): void
    {
        $w = $this->makeWorld();

        Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '900003',
            'full_name' => 'Siswa Tambahan A',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $todayName = Carbon::today()->locale('id')->dayName;
        $makeTodayDuty = function (array $studentData, Rayon $rayon) use ($todayName) {
            return DutySchedule::create([
                'rayon_id' => $rayon->id,
                'student_id' => $studentData['student']->id,
                'type' => 'rayon',
                'day' => $todayName,
                'rombel' => 'PPLG XI-1',
                'members' => $studentData['student']->full_name,
                'is_active' => true,
            ]);
        };

        $dutyA = $makeTodayDuty($w['a'], $w['rayonA']);
        $dutyB = $makeTodayDuty($w['b'], $w['rayonB']);
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        $responseCentralB = $this->actingAs($central)
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/dashboard')
            ->assertOk();

        $this->assertTrue($responseCentralB->viewData('isGlobalDashboard'));
        $this->assertSame(3, $responseCentralB->viewData('totalStudents'));
        $this->assertSame(['XI' => 3], $responseCentralB->viewData('classDistribution')->toArray());
        $this->assertSame(['PPLG' => 3], $responseCentralB->viewData('majorDistribution')->toArray());
        $this->assertSame(2, $responseCentralB->viewData('attendanceToday')['Hadir']);
        $this->assertSame(1, $responseCentralB->viewData('attendanceToday')['Belum Diisi']);
        $this->assertContains($dutyB->id, $responseCentralB->viewData('todayDuties')->pluck('id')->all());
        $this->assertNotContains($dutyA->id, $responseCentralB->viewData('todayDuties')->pluck('id')->all());

        $responseCentralA = $this->actingAs($central)
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->get('/dashboard')
            ->assertOk();

        $this->assertSame(3, $responseCentralA->viewData('totalStudents'));
        $this->assertContains($dutyA->id, $responseCentralA->viewData('todayDuties')->pluck('id')->all());
        $this->assertNotContains($dutyB->id, $responseCentralA->viewData('todayDuties')->pluck('id')->all());

        $responseAdminForced = $this->actingAs($w['adminA'])
            ->get('/dashboard?global=1&scope=global&isGlobalDashboard=1')
            ->assertOk();

        $this->assertFalse($responseAdminForced->viewData('isGlobalDashboard'));
        $this->assertSame(2, $responseAdminForced->viewData('totalStudents'));

        $responseStudentForced = $this->actingAs($w['a']['user'])
            ->get('/dashboard?global=1&scope=global')
            ->assertOk();

        $this->assertFalse($responseStudentForced->viewData('isGlobalDashboard'));
        $this->assertSame(2, $responseStudentForced->viewData('totalStudents'));
    }

    public function test_student_pages_search_and_filters_are_scoped_to_current_rayon(): void
    {
        $w = $this->makeWorld();

        $this->actingAs($w['adminA'])
            ->get('/students')
            ->assertOk()
            ->assertSee($w['a']['student']->full_name)
            ->assertDontSee($w['b']['student']->full_name);

        $this->actingAs($w['adminA'])
            ->get('/students?search=900002')
            ->assertOk()
            ->assertDontSee($w['b']['student']->full_name);

        $this->actingAs($w['adminA'])
            ->getJson('/students/search?q=Siswa')
            ->assertOk()
            ->assertJsonFragment(['full_name' => $w['a']['student']->full_name])
            ->assertJsonMissing(['full_name' => $w['b']['student']->full_name]);

        $this->actingAs($w['adminB'])
            ->getJson('/students/search?q=Siswa')
            ->assertOk()
            ->assertJsonFragment(['full_name' => $w['b']['student']->full_name])
            ->assertJsonMissing(['full_name' => $w['a']['student']->full_name]);

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/students')
            ->assertOk()
            ->assertSee($w['b']['student']->full_name)
            ->assertDontSee($w['a']['student']->full_name);

        $this->actingAs($w['a']['user'])
            ->getJson('/students/search?q=Siswa')
            ->assertOk()
            ->assertJsonFragment(['full_name' => $w['a']['student']->full_name])
            ->assertJsonMissing(['full_name' => $w['b']['student']->full_name])
            ->assertJsonMissing(['nis' => $w['b']['student']->nis]);

        $this->actingAs($w['a']['user'])
            ->get('/students')
            ->assertOk()
            ->assertSee($w['a']['student']->full_name)
            ->assertDontSee($w['b']['student']->full_name);

        $this->actingAs($w['a']['user'])
            ->get('/profil-saya')
            ->assertOk()
            ->assertSee($w['a']['student']->full_name)
            ->assertDontSee($w['b']['student']->full_name);

        $this->actingAs($w['a']['user'])
            ->get('/students/'.$w['b']['student']->id)
            ->assertNotFound();
    }

    public function test_student_bound_actions_reject_cross_rayon_and_ignore_spoofed_rayon(): void
    {
        $w = $this->makeWorld();

        $extraA = Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '900011',
            'full_name' => 'Extra Rayon A',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);
        $extraB = Student::create([
            'rayon_id' => $w['rayonB']->id,
            'nis' => '900012',
            'full_name' => 'Extra Rayon B',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $payloadB = [
            'nis' => $extraB->nis,
            'full_name' => 'Hasil Manipulasi',
            'class_level' => 'XI',
            'major' => 'PPLG',
            'rombel' => 'PPLG XI-1',
        ];

        $this->actingAs($w['adminA'])->get('/students/'.$extraB->id)->assertNotFound();
        $this->actingAs($w['adminA'])->get('/students/'.$extraB->id.'/edit')->assertNotFound();

        $this->actingAs($w['adminA'])
            ->put('/students/'.$extraB->id, $payloadB)
            ->assertNotFound();

        $this->assertDatabaseHas('students', ['id' => $extraB->id, 'full_name' => 'Extra Rayon B']);

        $this->actingAs($w['adminA'])->delete('/students/'.$extraB->id)->assertNotFound();

        $this->assertDatabaseHas('students', ['id' => $extraB->id]);

        $this->actingAs($w['adminA'])
            ->post('/students/accounts/generate', ['student_ids' => [$extraB->id]])
            ->assertSessionHasErrors('student_ids.0');

        $this->assertDatabaseMissing('users', ['nis' => $extraB->nis]);

        $this->actingAs($w['adminA'])->post("/students/{$extraB->id}/account")->assertNotFound();
        $this->actingAs($w['adminA'])->post("/students/{$extraB->id}/reset-password")->assertNotFound();
        $this->actingAs($w['adminA'])->post("/students/{$extraB->id}/account/toggle-status")->assertNotFound();

        $this->assertDatabaseMissing('users', ['nis' => $extraB->nis]);

        $this->actingAs($w['adminA'])
            ->post('/students/accounts/generate', ['student_ids' => [$extraA->id]])
            ->assertRedirect();

        $generatedUser = User::query()->where('nis', $extraA->nis)->firstOrFail();

        $this->assertSame($w['rayonA']->id, $generatedUser->rayon_id);
        $this->assertSame($generatedUser->id, $extraA->fresh()->user_id);
        $this->assertSame($extraA->id, $generatedUser->siswa_id);

        $this->actingAs($w['adminA'])
            ->post('/students', [
                'rayon_id' => $w['rayonB']->id,
                'nis' => '900013',
                'full_name' => 'Manipulasi Rayon',
                'class_level' => 'XI',
                'major' => 'PPLG',
                'rombel' => 'PPLG XI-1',
            ])
            ->assertRedirect(route('students.index'));

        $this->assertDatabaseHas('students', ['nis' => '900013', 'rayon_id' => $w['rayonA']->id]);

        $this->actingAs($w['adminA'])
            ->put('/students/'.$w['a']['student']->id, [
                'rayon_id' => $w['rayonB']->id,
                'nis' => $w['a']['student']->nis,
                'full_name' => $w['a']['student']->full_name,
                'class_level' => 'XI',
                'major' => 'PPLG',
                'rombel' => 'PPLG XI-1',
            ])
            ->assertRedirect(route('students.index'));

        $this->assertSame($w['rayonA']->id, $w['a']['student']->fresh()->rayon_id);

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/students/'.$w['a']['student']->id)
            ->assertNotFound();

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/students/'.$extraB->id)
            ->assertOk();
    }

    public function test_attendance_pages_recaps_filters_and_export_are_scoped_to_current_rayon(): void
    {
        $w = $this->makeWorld();
        $today = Carbon::today()->format('Y-m-d');

        $responseA = $this->actingAs($w['adminA'])
            ->get('/kehadiran-siswa?att_date='.$today.'&att_category=Hadir')
            ->assertOk()
            ->assertSee($w['a']['student']->full_name)
            ->assertDontSee($w['b']['student']->full_name);

        $this->assertSame(1, $responseA->viewData('attendanceRecap')['Hadir']);
        $this->assertSame(0, $responseA->viewData('attendanceRecap')['Belum Diisi']);
        $this->assertSame(1, $responseA->viewData('attendanceWeekRecap')['Hadir']);

        $responseB = $this->actingAs($w['adminB'])->get('/kehadiran-siswa')->assertOk();

        $responseB->assertSee($w['b']['student']->full_name);
        $responseB->assertDontSee($w['a']['student']->full_name);
        $this->assertSame(1, $responseB->viewData('attendanceRecap')['Hadir']);

        $responseSuper = $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/kehadiran-siswa')
            ->assertOk();

        $this->assertSame(1, $responseSuper->viewData('attendanceRecap')['Hadir']);
        $this->assertSame(1, $responseSuper->viewData('attendanceWeekRecap')['Hadir']);
        $responseSuper->assertSee($w['b']['student']->full_name);
        $responseSuper->assertDontSee($w['a']['student']->full_name);

        $responseStudent = $this->actingAs($w['a']['user'])->get('/kehadiran-siswa')->assertOk();

        $this->assertSame(1, $responseStudent->viewData('attendanceRecap')['Hadir']);
        $this->assertSame(1, $responseStudent->viewData('attendanceWeekRecap')['Hadir']);
        $responseStudent->assertSee($w['a']['student']->full_name);
        $responseStudent->assertDontSee($w['b']['student']->full_name);

        $export = $this->actingAs($w['adminA'])
            ->get('/kehadiran-siswa/export?att_date='.$today)
            ->assertOk();

        $this->assertStringContainsString($w['a']['student']->full_name, $export->streamedContent());
        $this->assertStringNotContainsString($w['b']['student']->full_name, $export->streamedContent());
    }

    public function test_attendance_writes_reject_cross_rayon_ids_without_changes(): void
    {
        $w = $this->makeWorld();
        $a = $w['a'];
        $b = $w['b'];
        $tomorrow = Carbon::today()->addDay()->format('Y-m-d');
        $dayAfter = Carbon::today()->addDays(2)->format('Y-m-d');

        $this->actingAs($w['adminA'])
            ->post('/attendances', [
                'student_id' => $b['student']->id,
                'attendance_date' => $tomorrow,
                'category' => 'Hadir',
            ])
            ->assertSessionHasErrors('student_id');

        $this->assertSame(0, StudentAttendance::query()
            ->where('siswa_id', $b['student']->id)
            ->whereDate('attendance_date', $tomorrow)
            ->count());

        $this->actingAs($w['adminA'])
            ->post('/attendances/bulk', [
                'attendance_date' => $tomorrow,
                'attendances' => [
                    $a['student']->id => ['category' => 'Izin'],
                    $b['student']->id => ['category' => 'Hadir'],
                ],
            ])
            ->assertSessionHasErrors('attendances');

        $this->assertSame(0, StudentAttendance::query()
            ->where('siswa_id', $a['student']->id)
            ->whereDate('attendance_date', $tomorrow)
            ->count());
        $this->assertSame(0, StudentAttendance::query()
            ->where('siswa_id', $b['student']->id)
            ->whereDate('attendance_date', $tomorrow)
            ->count());

        $this->actingAs($w['adminA'])
            ->post('/attendances/bulk', [
                'attendance_date' => $tomorrow,
                'attendances' => [
                    $a['student']->id => ['category' => 'Sakit'],
                ],
            ])
            ->assertRedirect('/kehadiran-siswa?att_date='.$tomorrow);

        $this->assertSame('Sakit', StudentAttendance::query()
            ->where('siswa_id', $a['student']->id)
            ->whereDate('attendance_date', $tomorrow)
            ->firstOrFail()
            ->category);

        $this->actingAs($w['adminA'])
            ->post('/attendances', [
                'student_id' => $a['student']->id,
                'attendance_date' => $dayAfter,
                'category' => 'Izin',
            ])
            ->assertRedirect('/kehadiran-siswa?att_date='.$dayAfter);

        $this->assertSame('Izin', StudentAttendance::query()
            ->where('siswa_id', $a['student']->id)
            ->whereDate('attendance_date', $dayAfter)
            ->firstOrFail()
            ->category);

        $this->actingAs($w['adminA'])->get("/attendances/{$b['attendance']->id}/edit")->assertNotFound();

        $this->actingAs($w['adminA'])
            ->put("/attendances/{$b['attendance']->id}", [
                'attendance_date' => $tomorrow,
                'category' => 'Alfa',
            ])
            ->assertNotFound();

        $this->assertSame('Hadir', $b['attendance']->fresh()->category);

        $this->actingAs($w['adminA'])->delete("/attendances/{$b['attendance']->id}")->assertNotFound();

        $this->assertDatabaseHas('student_attendances', ['id' => $b['attendance']->id]);

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->put("/attendances/{$a['attendance']->id}", [
                'attendance_date' => $tomorrow,
                'category' => 'Alfa',
            ])
            ->assertNotFound();

        $this->assertSame('Hadir', $a['attendance']->fresh()->category);
    }

    public function test_duty_pages_history_recap_student_and_export_are_scoped_to_current_rayon(): void
    {
        Storage::fake('local');
        $w = $this->makeWorld();
        $monday = Carbon::today()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');

        foreach (['a', 'b'] as $key) {
            $rayon = $key === 'a' ? $w['rayonA'] : $w['rayonB'];
            Storage::disk('local')->put("duties/file-{$key}.xlsx", 'isi file');
            DutySchedule::create([
                'rayon_id' => $rayon->id,
                'type' => 'rayon',
                'day' => 'Senin',
                'rombel' => 'PPLG XI-1',
                'members' => 'File Piket '.strtoupper($key),
                'file_path' => "duties/file-{$key}.xlsx",
                'file_name' => "file-{$key}.xlsx",
                'is_active' => true,
            ]);
            DutySchedule::create([
                'rayon_id' => $rayon->id,
                'student_id' => $w[$key]['student']->id,
                'type' => 'toilet',
                'day' => 'Senin',
                'rombel' => 'PPLG XI-1',
                'members' => $w[$key]['student']->full_name,
                'is_active' => true,
            ]);
        }

        $responseA = $this->actingAs($w['adminA'])
            ->get('/piket-rayon?date='.$monday)
            ->assertOk()
            ->assertSee($w['a']['student']->full_name)
            ->assertSee('File Piket A')
            ->assertDontSee($w['b']['student']->full_name)
            ->assertDontSee('File Piket B');

        $this->assertSame(1, $responseA->viewData('dutyRecap')['total']);

        $this->actingAs($w['adminA'])
            ->get('/piket-toilet?date='.$monday)
            ->assertOk()
            ->assertSee($w['a']['student']->full_name)
            ->assertDontSee($w['b']['student']->full_name);

        $this->actingAs($w['adminA'])
            ->get('/piket-rayon/riwayat?search=Siswa')
            ->assertOk()
            ->assertSee($w['a']['student']->full_name)
            ->assertDontSee($w['b']['student']->full_name);

        $this->actingAs($w['adminA'])
            ->get('/piket-rayon/riwayat?search='.$w['b']['student']->nis)
            ->assertOk()
            ->assertDontSee($w['b']['student']->full_name);

        $responseSuper = $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/piket-rayon?date='.$monday)
            ->assertOk()
            ->assertSee($w['b']['student']->full_name)
            ->assertDontSee($w['a']['student']->full_name);

        $this->assertSame(1, $responseSuper->viewData('dutyRecap')['total']);

        $this->actingAs($w['a']['user'])
            ->get('/piket-rayon?date='.$monday)
            ->assertOk()
            ->assertSee($w['a']['student']->full_name)
            ->assertSee('File Piket A')
            ->assertDontSee($w['b']['student']->full_name)
            ->assertDontSee('File Piket B');

        $export = $this->actingAs($w['adminA'])
            ->get('/piket-rayon/riwayat/export?date='.$monday)
            ->assertOk();

        $this->assertStringContainsString($w['a']['student']->full_name, $export->streamedContent());
        $this->assertStringNotContainsString($w['b']['student']->full_name, $export->streamedContent());
    }

    public function test_duty_bound_writes_and_execution_pairs_reject_cross_rayon(): void
    {
        Storage::fake('local');
        $w = $this->makeWorld();
        $a = $w['a'];
        $b = $w['b'];
        $nextMonday = Carbon::today()->startOfWeek(Carbon::MONDAY)->addWeek();
        $markDate = Carbon::today()->startOfWeek(Carbon::MONDAY)->addWeeks(2);

        $makeFileDuty = function (string $key, Rayon $rayon) {
            Storage::disk('local')->put("duties/bound-{$key}.xlsx", 'isi file');

            return DutySchedule::create([
                'rayon_id' => $rayon->id,
                'type' => 'rayon',
                'day' => 'Senin',
                'rombel' => 'PPLG XI-1',
                'members' => 'File Bound '.strtoupper($key),
                'file_path' => "duties/bound-{$key}.xlsx",
                'file_name' => "bound-{$key}.xlsx",
                'is_active' => true,
            ]);
        };

        $fileA = $makeFileDuty('a', $w['rayonA']);
        $fileB = $makeFileDuty('b', $w['rayonB']);

        $this->actingAs($w['adminA'])->get("/duties/{$b['duty']->id}/edit")->assertNotFound();

        $this->actingAs($w['adminA'])
            ->put("/duties/{$b['duty']->id}", [
                'student_id' => $b['student']->id,
                'day' => 'Senin',
            ])
            ->assertNotFound();

        $this->assertSame($b['student']->full_name, $b['duty']->fresh()->members);

        $this->actingAs($w['adminA'])->delete("/duties/{$fileB->id}")->assertNotFound();

        $this->assertDatabaseHas('duty_schedules', ['id' => $fileB->id]);
        $this->assertTrue(Storage::disk('local')->exists($fileB->file_path));

        $this->actingAs($w['adminA'])->get("/duties/{$fileB->id}/download")->assertNotFound();

        $this->assertDatabaseMissing('downloads', [
            'user_id' => $w['adminA']->id,
            'downloadable_type' => DutySchedule::class,
            'downloadable_id' => $fileB->id,
        ]);

        $this->actingAs($w['a']['user'])->get("/duties/{$fileB->id}/download")->assertNotFound();

        $this->actingAs($w['adminA'])->get("/duties/{$fileA->id}/download")->assertOk();

        $this->assertDatabaseHas('downloads', [
            'user_id' => $w['adminA']->id,
            'downloadable_type' => DutySchedule::class,
            'downloadable_id' => $fileA->id,
        ]);

        $this->actingAs($w['adminA'])
            ->post('/piket-rayon/siswa', [
                'student_id' => $b['student']->id,
                'day' => 'Selasa',
            ])
            ->assertSessionHasErrors('student_id');

        $this->assertDatabaseMissing('duty_schedules', [
            'student_id' => $b['student']->id,
            'day' => 'Selasa',
        ]);

        $this->actingAs($w['adminA'])
            ->post('/piket-rayon/siswa', [
                'student_id' => $a['student']->id,
                'day' => 'Selasa',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('duty_schedules', [
            'rayon_id' => $w['rayonA']->id,
            'student_id' => $a['student']->id,
            'day' => 'Selasa',
        ]);

        $this->actingAs($w['adminA'])
            ->post('/duties', [
                'rayon_id' => $w['rayonB']->id,
                'type' => 'rayon',
                'day' => 'Rabu',
                'rombel' => 'PPLG XI-1',
                'members' => 'Jadwal Manipulasi',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('duty_schedules', [
            'rayon_id' => $w['rayonA']->id,
            'members' => 'Jadwal Manipulasi',
        ]);

        $this->actingAs($w['adminA'])
            ->put("/duties/{$fileA->id}", [
                'rayon_id' => $w['rayonB']->id,
                'type' => 'rayon',
                'day' => 'Rabu',
                'rombel' => 'PPLG XI-1',
                'members' => 'File A Berubah',
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertSame($w['rayonA']->id, $fileA->fresh()->rayon_id);

        $countOn = fn (int $studentId, Carbon $date) => DutyExecution::query()
            ->where('siswa_id', $studentId)
            ->whereDate('execution_date', $date)
            ->count();

        $this->actingAs($w['adminA'])
            ->post('/duty-executions', [
                'duty_schedule_id' => $fileB->id,
                'student_id' => $a['student']->id,
                'execution_date' => $nextMonday->format('Y-m-d'),
                'status' => 'Sudah Piket',
            ])
            ->assertSessionHasErrors('duty_schedule_id');

        $this->assertSame(0, $countOn($a['student']->id, $nextMonday));

        $this->actingAs($w['adminA'])
            ->post('/duty-executions', [
                'duty_schedule_id' => $fileA->id,
                'student_id' => $b['student']->id,
                'execution_date' => $nextMonday->format('Y-m-d'),
                'status' => 'Sudah Piket',
            ])
            ->assertSessionHasErrors('student_id');

        $this->assertSame(0, $countOn($b['student']->id, $nextMonday));

        $this->actingAs($w['adminA'])
            ->post('/duty-executions/by-student', [
                'student_id' => $b['student']->id,
                'type' => 'rayon',
                'execution_date' => $nextMonday->format('Y-m-d'),
                'status' => 'Sudah Piket',
            ])
            ->assertSessionHasErrors('student_id');

        $this->assertSame(0, $countOn($b['student']->id, $nextMonday));

        $crossLinkedSchedule = DutySchedule::create([
            'rayon_id' => $w['rayonA']->id,
            'student_id' => $b['student']->id,
            'type' => 'rayon',
            'day' => 'Senin',
            'rombel' => 'PPLG XI-1',
            'members' => $b['student']->full_name,
            'is_active' => true,
        ]);

        $this->actingAs($w['adminA'])
            ->post('/duty-executions', [
                'duty_schedule_id' => $crossLinkedSchedule->id,
                'student_id' => $a['student']->id,
                'execution_date' => $nextMonday->format('Y-m-d'),
                'status' => 'Sudah Piket',
            ])
            ->assertNotFound();

        $this->assertSame(0, $countOn($b['student']->id, $nextMonday));

        $this->actingAs($w['adminA'])
            ->post('/duty-executions/by-student', [
                'student_id' => $a['student']->id,
                'type' => 'rayon',
                'execution_date' => $nextMonday->format('Y-m-d'),
                'status' => 'Sudah Piket',
            ])
            ->assertRedirect();

        $this->assertSame(1, $countOn($a['student']->id, $nextMonday));

        $this->actingAs($w['adminA'])
            ->post('/duty-executions/mark-all', [
                'type' => 'rayon',
                'execution_date' => $markDate->format('Y-m-d'),
            ])
            ->assertRedirect();

        $this->assertSame(1, $countOn($a['student']->id, $markDate));
        $this->assertSame(0, $countOn($b['student']->id, $markDate));

        $this->actingAs($w['adminA'])
            ->put("/duty-executions/{$b['execution']->id}", [
                'status' => 'Izin',
            ])
            ->assertNotFound();

        $this->assertSame('Sudah Piket', $b['execution']->fresh()->status);

        $this->actingAs($w['adminA'])->delete("/duty-executions/{$b['execution']->id}")->assertNotFound();

        $this->assertDatabaseHas('duty_executions', ['id' => $b['execution']->id]);
    }

    public function test_lesson_schedules_are_scoped_to_current_rayon(): void
    {
        Storage::fake('local');
        $w = $this->makeWorld();

        Schedule::create([
            'rayon_id' => $w['rayonA']->id,
            'rombel' => 'PPLG XI-9',
            'title' => 'Jadwal Filter A',
            'uploaded_by' => $w['adminA']->id,
        ]);
        Storage::disk('local')->put('schedules/jadwal-a.pdf', 'isi a');
        Storage::disk('local')->put('schedules/jadwal-b.pdf', 'isi b');
        $w['a']['schedule']->update(['file_path' => 'schedules/jadwal-a.pdf', 'file_name' => 'jadwal-a.pdf']);
        $w['b']['schedule']->update(['file_path' => 'schedules/jadwal-b.pdf', 'file_name' => 'jadwal-b.pdf']);

        $this->actingAs($w['adminA'])
            ->get('/schedules')
            ->assertOk()
            ->assertSee($w['a']['schedule']->title)
            ->assertDontSee($w['b']['schedule']->title);

        $this->actingAs($w['adminA'])
            ->get('/schedules?rombel=XI-9')
            ->assertOk()
            ->assertSee('Jadwal Filter A')
            ->assertDontSee($w['b']['schedule']->title);

        $this->actingAs($w['adminB'])
            ->get('/schedules')
            ->assertOk()
            ->assertSee($w['b']['schedule']->title)
            ->assertDontSee($w['a']['schedule']->title)
            ->assertDontSee('Jadwal Filter A');

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/schedules')
            ->assertOk()
            ->assertSee($w['b']['schedule']->title)
            ->assertDontSee($w['a']['schedule']->title);

        $this->actingAs($w['a']['user'])
            ->get('/schedules')
            ->assertOk()
            ->assertSee($w['a']['schedule']->title)
            ->assertDontSee($w['b']['schedule']->title);

        $this->actingAs($w['adminA'])->get("/schedules/{$w['b']['schedule']->id}/edit")->assertNotFound();

        $this->actingAs($w['adminA'])
            ->put("/schedules/{$w['b']['schedule']->id}", [
                'rombel' => 'PPLG XI-1',
                'title' => 'Hasil Manipulasi',
            ])
            ->assertNotFound();

        $this->assertSame($w['b']['schedule']->title, $w['b']['schedule']->fresh()->title);

        $this->actingAs($w['adminA'])->delete("/schedules/{$w['b']['schedule']->id}")->assertNotFound();

        $this->assertDatabaseHas('schedules', ['id' => $w['b']['schedule']->id]);
        $this->assertTrue(Storage::disk('local')->exists('schedules/jadwal-b.pdf'));

        $this->actingAs($w['adminA'])
            ->get("/schedules/{$w['b']['schedule']->id}/download")
            ->assertNotFound();

        $this->assertDatabaseMissing('downloads', [
            'user_id' => $w['adminA']->id,
            'downloadable_type' => Schedule::class,
            'downloadable_id' => $w['b']['schedule']->id,
        ]);

        $this->actingAs($w['a']['user'])
            ->get("/schedules/{$w['a']['schedule']->id}/download")
            ->assertOk();

        $this->assertDatabaseHas('downloads', [
            'user_id' => $w['a']['user']->id,
            'downloadable_type' => Schedule::class,
            'downloadable_id' => $w['a']['schedule']->id,
        ]);

        $this->actingAs($w['adminA'])
            ->post('/schedules', [
                'rayon_id' => $w['rayonB']->id,
                'rombel' => 'PPLG XI-1',
                'title' => 'Jadwal Manipulasi Rayon',
                'file' => UploadedFile::fake()->create('jadwal.xlsx', 100, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            ])
            ->assertRedirect(route('schedules.index'));

        $this->assertDatabaseHas('schedules', [
            'rayon_id' => $w['rayonA']->id,
            'title' => 'Jadwal Manipulasi Rayon',
        ]);

        $this->actingAs($w['adminA'])
            ->put("/schedules/{$w['a']['schedule']->id}", [
                'rayon_id' => $w['rayonB']->id,
                'rombel' => 'PPLG XI-2',
                'title' => 'Jadwal A Berubah',
            ])
            ->assertRedirect(route('schedules.index'));

        $this->assertSame($w['rayonA']->id, $w['a']['schedule']->fresh()->rayon_id);

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get("/schedules/{$w['a']['schedule']->id}/edit")
            ->assertNotFound();
    }

    public function test_events_are_scoped_to_current_rayon_and_publication_status(): void
    {
        Storage::fake('local');
        $w = $this->makeWorld();

        foreach (['a', 'b'] as $key) {
            Storage::disk('local')->put("events/attachments/{$key}.pdf", 'isi '.$key);
            Storage::disk('local')->put("events/banner-{$key}.jpg", 'banner '.$key);
            $w[$key]['event']->update([
                'attachment_path' => "events/attachments/{$key}.pdf",
                'attachment_name' => "{$key}.pdf",
                'banner_path' => "events/banner-{$key}.jpg",
            ]);
        }

        $this->actingAs($w['adminA'])
            ->get('/events')
            ->assertOk()
            ->assertSee($w['a']['event']->title)
            ->assertSee($w['draftA']->title)
            ->assertDontSee($w['b']['event']->title);

        $this->actingAs($w['adminB'])
            ->get('/events')
            ->assertOk()
            ->assertSee($w['b']['event']->title)
            ->assertDontSee($w['a']['event']->title)
            ->assertDontSee($w['draftA']->title);

        $this->actingAs($w['a']['user'])
            ->get('/events')
            ->assertOk()
            ->assertSee($w['a']['event']->title)
            ->assertDontSee($w['b']['event']->title)
            ->assertDontSee($w['draftA']->title);

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/events')
            ->assertOk()
            ->assertSee($w['b']['event']->title)
            ->assertDontSee($w['a']['event']->title)
            ->assertDontSee($w['draftA']->title);

        $this->actingAs($w['a']['user'])->get("/events/{$w['draftA']->id}")->assertNotFound();
        $this->actingAs($w['a']['user'])->get("/events/{$w['b']['event']->id}")->assertNotFound();
        $this->actingAs($w['adminA'])->get("/events/{$w['b']['event']->id}")->assertNotFound();
        $this->actingAs($w['adminA'])->get("/events/{$w['draftA']->id}")->assertOk();

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get("/events/{$w['a']['event']->id}")
            ->assertNotFound();

        $this->actingAs($w['adminA'])->get("/events/{$w['b']['event']->id}/edit")->assertNotFound();

        $this->actingAs($w['adminA'])
            ->put("/events/{$w['b']['event']->id}", [
                'title' => 'Hasil Manipulasi',
                'description' => 'Coba ubah lintas rayon.',
                'starts_at' => now()->addDay()->format('Y-m-d H:i:s'),
            ])
            ->assertNotFound();

        $this->assertSame($w['b']['event']->title, $w['b']['event']->fresh()->title);

        $this->actingAs($w['adminA'])->delete("/events/{$w['b']['event']->id}")->assertNotFound();

        $this->assertDatabaseHas('events', ['id' => $w['b']['event']->id]);
        $this->assertTrue(Storage::disk('local')->exists('events/attachments/b.pdf'));
        $this->assertTrue(Storage::disk('local')->exists('events/banner-b.jpg'));

        $this->actingAs($w['adminA'])
            ->get("/events/{$w['b']['event']->id}/attachment")
            ->assertNotFound();

        $this->assertDatabaseMissing('downloads', [
            'user_id' => $w['adminA']->id,
            'downloadable_type' => Event::class,
            'downloadable_id' => $w['b']['event']->id,
        ]);

        $this->actingAs($w['a']['user'])
            ->get("/events/{$w['a']['event']->id}/attachment")
            ->assertOk();

        $this->assertDatabaseHas('downloads', [
            'user_id' => $w['a']['user']->id,
            'downloadable_type' => Event::class,
            'downloadable_id' => $w['a']['event']->id,
        ]);

        $this->actingAs($w['adminA'])
            ->post('/events', [
                'rayon_id' => $w['rayonB']->id,
                'title' => 'Event Manipulasi Rayon',
                'description' => 'Coba buat lintas rayon.',
                'starts_at' => now()->addDay()->format('Y-m-d H:i:s'),
                'attachment' => UploadedFile::fake()->create('lampiran.xlsx', 100, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            ])
            ->assertRedirect(route('events.index'));

        $this->assertDatabaseHas('events', [
            'rayon_id' => $w['rayonA']->id,
            'title' => 'Event Manipulasi Rayon',
        ]);

        $this->actingAs($w['adminA'])
            ->put("/events/{$w['a']['event']->id}", [
                'rayon_id' => $w['rayonB']->id,
                'title' => 'Event A Berubah',
                'description' => 'Perubahan dalam rayon.',
                'starts_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
                'is_published' => true,
            ])
            ->assertRedirect(route('events.index'));

        $this->assertSame($w['rayonA']->id, $w['a']['event']->fresh()->rayon_id);
    }

    public function test_event_banner_serving_requires_rayon_authorization(): void
    {
        Storage::fake('local');
        $w = $this->makeWorld();

        foreach (['a', 'b'] as $key) {
            Storage::disk('local')->put("events/banner-{$key}.jpg", 'banner '.$key);
            $w[$key]['event']->update(['banner_path' => "events/banner-{$key}.jpg"]);
        }

        Storage::disk('local')->put('events/banner-draft.jpg', 'banner draft');
        $w['draftA']->update(['banner_path' => 'events/banner-draft.jpg']);

        $this->get("/events/{$w['a']['event']->id}/banner")->assertRedirect('/login');

        $this->actingAs($w['a']['user'])
            ->get("/events/{$w['a']['event']->id}/banner")
            ->assertOk();

        $this->actingAs($w['a']['user'])
            ->get("/events/{$w['b']['event']->id}/banner")
            ->assertNotFound();

        $this->actingAs($w['a']['user'])
            ->get("/events/{$w['draftA']->id}/banner")
            ->assertNotFound();

        $this->actingAs($w['adminA'])
            ->get("/events/{$w['draftA']->id}/banner")
            ->assertOk();

        $this->actingAs($w['adminA'])
            ->get("/events/{$w['b']['event']->id}/banner")
            ->assertNotFound();

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get("/events/{$w['a']['event']->id}/banner")
            ->assertNotFound();

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get("/events/{$w['b']['event']->id}/banner")
            ->assertOk();

        $this->actingAs($w['a']['user'])
            ->get('/events')
            ->assertOk()
            ->assertSee('/events/'.$w['a']['event']->id.'/banner', false)
            ->assertDontSee('storage/events/banner-a.jpg', false);
    }

    public function test_private_files_reject_unsigned_storage_url_and_new_uploads_use_local_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $w = $this->makeWorld();

        Storage::disk('local')->put('events/banner-langsung.jpg', 'isi banner');

        $this->get('/storage/events/banner-langsung.jpg')->assertForbidden();

        $this->actingAs($w['adminA'])
            ->post('/schedules', [
                'rombel' => 'PPLG XI-1',
                'title' => 'Jadwal Privat Baru',
                'file' => UploadedFile::fake()->create('jadwal-baru.xlsx', 100, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            ])
            ->assertRedirect(route('schedules.index'));

        $schedule = Schedule::query()->where('title', 'Jadwal Privat Baru')->firstOrFail();

        $this->assertTrue(Storage::disk('local')->exists($schedule->file_path));
        $this->assertFalse(Storage::disk('public')->exists($schedule->file_path));

        $this->actingAs($w['adminA'])
            ->post('/events', [
                'title' => 'Event Privat Baru',
                'description' => 'Pengujian unggahan privat.',
                'starts_at' => now()->addDay()->format('Y-m-d H:i:s'),
                'banner' => UploadedFile::fake()->image('banner-baru.jpg', 800, 400),
            ])
            ->assertRedirect(route('events.index'));

        $event = Event::query()->where('title', 'Event Privat Baru')->firstOrFail();

        $this->assertTrue(Storage::disk('local')->exists($event->banner_path));
        $this->assertFalse(Storage::disk('public')->exists($event->banner_path));
    }

    public function test_central_admin_context_switch_and_policy_follow_active_rayon(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        $this->assertTrue($central->isCentralAdmin());
        $this->assertTrue($central->isGlobalOperator());
        $this->assertTrue($central->canManageRayon());
        $this->assertTrue($central->isAdmin());
        $this->assertTrue($central->hasKnownRole());
        $this->assertFalse($central->isSuperAdmin());

        $this->actingAs($central)
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/dashboard')
            ->assertOk();

        $this->assertSame($w['rayonB']->id, app(CurrentRayon::class)->id());

        $this->actingAs($central)
            ->post(route('rayon.switch'), ['rayon_id' => $w['rayonA']->id])
            ->assertRedirect()
            ->assertSessionHas('active_rayon_id', $w['rayonA']->id);

        $this->actingAs($central)->get('/dashboard')->assertOk();

        $this->assertSame($w['rayonA']->id, app(CurrentRayon::class)->id());

        $countsBefore = [User::count(), Student::count()];

        $this->actingAs($w['adminA'])
            ->post(route('rayon.switch'), ['rayon_id' => $w['rayonB']->id])
            ->assertForbidden()
            ->assertSessionHas('active_rayon_id', $w['rayonA']->id);

        $this->actingAs($w['a']['user'])
            ->post(route('rayon.switch'), ['rayon_id' => $w['rayonB']->id])
            ->assertForbidden();

        $this->assertSame($countsBefore, [User::count(), Student::count()]);
        $this->assertNull($central->fresh()->rayon_id);

        app(CurrentRayon::class)->set($w['rayonB']);

        foreach (['student', 'schedule', 'event', 'duty', 'attendance', 'execution'] as $key) {
            $this->assertTrue($central->can('view', $w['b'][$key]), "central view {$key} B saat B aktif");
            $this->assertFalse($central->can('view', $w['a'][$key]), "central view {$key} A saat B aktif");
        }

        app()->forgetScopedInstances();

        $this->assertNull(app(CurrentRayon::class)->id());

        $this->actingAs($w['adminA'])->get('/dashboard')->assertOk();

        $this->assertSame($w['rayonA']->id, app(CurrentRayon::class)->id());
    }

    public function test_unknown_role_is_rejected_by_resolve_rayon(): void
    {
        $w = $this->makeWorld();
        $unknown = User::factory()->create(['role' => 'manager', 'rayon_id' => $w['rayonA']->id]);

        $countsBefore = [User::count(), Student::count()];

        $this->assertFalse($unknown->hasKnownRole());

        $this->actingAs($unknown)->get('/dashboard')->assertForbidden();

        $this->assertSame($countsBefore, [User::count(), Student::count()]);
    }

    public function test_staff_account_creation_follows_role_hierarchy(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $countBefore = User::count();

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->post('/users', [
                'name' => 'Central Baru',
                'email' => 'central.baru@example.test',
                'password' => 'password123',
                'role' => 'central_admin',
            ])
            ->assertRedirect(route('users.index'));

        $createdCentral = User::query()->where('email', 'central.baru@example.test')->firstOrFail();

        $this->assertSame('central_admin', $createdCentral->role);
        $this->assertNull($createdCentral->rayon_id);
        $this->assertTrue((bool) $createdCentral->must_change_password);

        $this->actingAs($w['superAdmin'])
            ->post('/users', [
                'name' => 'Admin B Baru',
                'email' => 'admin.b.baru@example.test',
                'password' => 'password123',
                'role' => 'admin',
                'rayon_id' => $w['rayonB']->id,
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'admin.b.baru@example.test',
            'role' => 'admin',
            'rayon_id' => $w['rayonB']->id,
        ]);

        $this->actingAs($central)
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->post('/users', [
                'name' => 'Admin B Central',
                'email' => 'admin.b.central@example.test',
                'password' => 'password123',
                'role' => 'admin',
                'rayon_id' => $w['rayonB']->id,
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'admin.b.central@example.test',
            'rayon_id' => $w['rayonB']->id,
        ]);

        $this->actingAs($central)
            ->post('/users', [
                'name' => 'Super Palsu',
                'email' => 'super.palsu@example.test',
                'password' => 'password123',
                'role' => 'super_admin',
            ])
            ->assertForbidden();

        $this->actingAs($central)
            ->post('/users', [
                'name' => 'Central Palsu',
                'email' => 'central.palsu@example.test',
                'password' => 'password123',
                'role' => 'central_admin',
            ])
            ->assertForbidden();

        $this->actingAs($w['adminA'])
            ->post('/users', [
                'name' => 'Admin Palsu',
                'email' => 'admin.palsu@example.test',
                'password' => 'password123',
                'role' => 'admin',
                'rayon_id' => $w['rayonB']->id,
            ])
            ->assertForbidden();

        $this->actingAs($w['superAdmin'])
            ->post('/users', [
                'name' => 'Siswa Lewat Users',
                'email' => 'siswa.lewat@example.test',
                'password' => 'password123',
                'role' => 'student',
                'rayon_id' => $w['rayonA']->id,
            ])
            ->assertSessionHasErrors('student_id');

        $this->actingAs($w['superAdmin'])
            ->post('/users', [
                'name' => 'Central Berayor',
                'email' => 'central.berayor@example.test',
                'password' => 'password123',
                'role' => 'central_admin',
                'rayon_id' => $w['rayonB']->id,
            ])
            ->assertSessionHasErrors('rayon_id');

        $this->assertSame($countBefore + 3, User::count());
        $this->assertDatabaseMissing('users', ['email' => 'super.palsu@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'central.palsu@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'admin.palsu@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'siswa.lewat@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'central.berayor@example.test']);
    }

    public function test_account_reset_and_toggle_follow_role_hierarchy(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $central2 = User::factory()->create([
            'role' => 'central_admin',
            'rayon_id' => null,
            'name' => 'Central Lain',
        ]);

        $this->actingAs($central)
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->get('/users')
            ->assertOk()
            ->assertSee($w['rayonA']->name)
            ->assertSee($w['rayonB']->name)
            ->assertDontSee($w['adminB']->name)
            ->assertDontSee($w['b']['user']->name)
            ->assertDontSee($w['superAdmin']->name)
            ->assertDontSee($central2->name);

        $superHash = $w['superAdmin']->password;
        $central2Hash = $central2->password;
        $adminBHash = $w['adminB']->password;

        $this->actingAs($central)
            ->post("/users/{$w['adminB']->id}/reset-password")
            ->assertRedirect();

        $this->assertNotSame($adminBHash, $w['adminB']->fresh()->password);
        $this->assertTrue((bool) $w['adminB']->fresh()->must_change_password);

        $this->actingAs($central)
            ->post("/users/{$w['adminB']->id}/toggle-status")
            ->assertRedirect();

        $this->assertSame('Dinonaktifkan', $w['adminB']->fresh()->account_status);

        $this->actingAs($central)->post("/users/{$w['superAdmin']->id}/reset-password")->assertNotFound();
        $this->assertSame($superHash, $w['superAdmin']->fresh()->password);

        $this->actingAs($central)->post("/users/{$central2->id}/reset-password")->assertNotFound();
        $this->assertSame($central2Hash, $central2->fresh()->password);

        $centralHash = $central->password;

        $this->actingAs($central)
            ->post("/users/{$central->id}/reset-password")
            ->assertSessionHasErrors('password');

        $this->assertSame($centralHash, $central->fresh()->password);

        $this->actingAs($central)
            ->post("/users/{$central->id}/toggle-status")
            ->assertSessionHasErrors('status');

        $this->assertSame('Aktif', $central->fresh()->account_status);

        $studentBHash = $w['b']['user']->password;

        $this->actingAs($w['adminA'])
            ->post("/students/{$w['b']['student']->id}/reset-password")
            ->assertNotFound();

        $this->assertSame($studentBHash, $w['b']['user']->fresh()->password);

        $this->actingAs($central)
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->post("/students/{$w['b']['student']->id}/reset-password")
            ->assertRedirect();

        $this->assertNotSame($studentBHash, $w['b']['user']->fresh()->password);

        $this->actingAs($central)
            ->post("/students/{$w['b']['student']->id}/account/toggle-status")
            ->assertRedirect();

        $this->assertSame('Dinonaktifkan', $w['b']['user']->fresh()->account_status);

        $this->actingAs($w['a']['user'])
            ->post("/users/{$w['adminB']->id}/reset-password")
            ->assertForbidden();
    }

    public function test_super_admin_manages_rayons_with_immutable_code(): void
    {
        $w = $this->makeWorld();

        $this->actingAs($w['superAdmin'])
            ->get('/rayons')
            ->assertOk()
            ->assertSee($w['rayonA']->name)
            ->assertSee($w['rayonB']->name);

        $this->actingAs($w['superAdmin'])
            ->post('/rayons', [
                'name' => 'Rayon C',
                'code' => 'rayon-c',
                'description' => 'Rayon baru pengujian.',
            ])
            ->assertRedirect(route('rayons.index'));

        $rayonC = Rayon::query()->where('code', 'rayon-c')->firstOrFail();

        $this->assertTrue((bool) $rayonC->is_active);

        $this->actingAs($w['superAdmin'])
            ->post('/rayons', [
                'name' => 'Rayon Duplikat',
                'code' => 'rayon-c',
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($w['superAdmin'])
            ->post('/rayons', [
                'name' => 'Rayon Kode Salah',
                'code' => 'Rayon C!',
            ])
            ->assertSessionHasErrors('code');

        $this->assertSame(1, Rayon::query()->where('code', 'rayon-c')->count());

        $this->actingAs($w['superAdmin'])
            ->put("/rayons/{$rayonC->id}", [
                'name' => 'Rayon C Berubah',
                'code' => 'rayon-lain',
                'description' => 'Keterangan berubah.',
                'is_active' => false,
            ])
            ->assertRedirect(route('rayons.index'));

        $rayonC->refresh();

        $this->assertSame('Rayon C Berubah', $rayonC->name);
        $this->assertSame('rayon-c', $rayonC->code);
        $this->assertFalse((bool) $rayonC->is_active);

        $this->actingAs($w['superAdmin'])
            ->put("/rayons/{$rayonC->id}", [
                'name' => 'Rayon C Berubah',
                'is_active' => true,
            ])
            ->assertRedirect(route('rayons.index'));

        $this->assertTrue((bool) $rayonC->fresh()->is_active);

        $this->actingAs($w['superAdmin'])->delete("/rayons/{$rayonC->id}")->assertRedirect(route('rayons.index'));

        $this->assertDatabaseMissing('rayons', ['id' => $rayonC->id]);
    }

    public function test_rayon_with_related_data_cannot_be_deleted(): void
    {
        $w = $this->makeWorld();

        foreach (['students', 'users', 'schedules', 'events', 'dutySchedules'] as $relation) {
            $this->actingAs($w['superAdmin'])
                ->delete("/rayons/{$w['rayonA']->id}")
                ->assertSessionHasErrors('rayon');

            $this->assertDatabaseHas('rayons', ['id' => $w['rayonA']->id]);
        }

        $cases = [
            'students' => fn (Rayon $rayon) => Student::create([
                'rayon_id' => $rayon->id,
                'nis' => '910101',
                'full_name' => 'Siswa Kasus Hapus',
                'class_level' => 'XI',
                'rombel' => 'PPLG XI-1',
                'major' => 'PPLG',
            ]),
            'users' => fn (Rayon $rayon) => User::factory()->create(['rayon_id' => $rayon->id]),
            'schedules' => fn (Rayon $rayon) => Schedule::create([
                'rayon_id' => $rayon->id,
                'rombel' => 'PPLG XI-1',
                'title' => 'Jadwal Kasus Hapus',
                'uploaded_by' => $w['superAdmin']->id,
            ]),
            'events' => fn (Rayon $rayon) => Event::create([
                'rayon_id' => $rayon->id,
                'title' => 'Event Kasus Hapus',
                'description' => 'Pengujian.',
                'starts_at' => now()->addDay(),
                'created_by' => $w['superAdmin']->id,
            ]),
            'dutySchedules' => fn (Rayon $rayon) => DutySchedule::create([
                'rayon_id' => $rayon->id,
                'type' => 'rayon',
                'day' => 'Senin',
                'rombel' => 'PPLG XI-1',
                'members' => 'Kasus Hapus',
                'is_active' => true,
            ]),
        ];

        foreach ($cases as $name => $createChild) {
            $rayon = Rayon::create([
                'name' => 'Rayon Kasus '.$name,
                'code' => 'kasus-'.$name,
                'is_active' => true,
            ]);
            $createChild($rayon);

            $this->actingAs($w['superAdmin'])
                ->delete("/rayons/{$rayon->id}")
                ->assertSessionHasErrors('rayon');

            $this->assertDatabaseHas('rayons', ['id' => $rayon->id]);
        }
    }

    public function test_rayon_crud_rejects_non_super_admin_roles(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $emptyRayon = Rayon::create([
            'name' => 'Rayon Kosong',
            'code' => 'rayon-kosong',
            'is_active' => true,
        ]);

        $this->get('/rayons')->assertRedirect('/login');

        foreach ([$central, $w['adminA'], $w['a']['user']] as $actor) {
            $this->actingAs($actor)->get('/rayons')->assertForbidden();

            $this->actingAs($actor)
                ->post('/rayons', [
                    'name' => 'Rayon Terlarang',
                    'code' => 'rayon-terlarang',
                ])
                ->assertForbidden();

            $this->actingAs($actor)
                ->put("/rayons/{$w['rayonA']->id}", [
                    'name' => 'Rayon Diretas',
                    'is_active' => false,
                ])
                ->assertForbidden();

            $this->actingAs($actor)->delete("/rayons/{$emptyRayon->id}")->assertForbidden();
        }

        $this->assertDatabaseMissing('rayons', ['code' => 'rayon-terlarang']);
        $this->assertSame($w['rayonA']->name, $w['rayonA']->fresh()->name);
        $this->assertDatabaseHas('rayons', ['id' => $emptyRayon->id]);
    }

    public function test_super_admin_can_assign_rayon_to_orphan_student_account(): void
    {
        $w = $this->makeWorld();
        $orphan = User::factory()->create([
            'role' => 'student',
            'rayon_id' => null,
            'siswa_id' => null,
        ]);

        $this->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
            ->assertRedirect('/login');

        $this->actingAs($orphan)->get('/dashboard')->assertForbidden();

        $passwordBefore = $orphan->password;
        $studentsBefore = Student::count();

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
            ->assertRedirect();

        $orphan->refresh();

        $this->assertSame($w['rayonB']->id, $orphan->rayon_id);
        $this->assertSame('student', $orphan->role);
        $this->assertNull($orphan->siswa_id);
        $this->assertSame($passwordBefore, $orphan->password);
        $this->assertSame('Aktif', $orphan->account_status);
        $this->assertSame($studentsBefore, Student::count());
        $this->assertFalse($orphan->student()->exists());

        $this->actingAs($orphan)->get('/dashboard')->assertOk();

        $this->assertSame($w['rayonB']->id, app(CurrentRayon::class)->id());

        $this->actingAs($orphan)
            ->get('/schedules')
            ->assertOk()
            ->assertSee($w['b']['schedule']->title)
            ->assertDontSee($w['a']['schedule']->title);

        $this->actingAs($orphan)
            ->get('/events')
            ->assertOk()
            ->assertSee($w['b']['event']->title)
            ->assertDontSee($w['a']['event']->title);

        $attendancePage = $this->actingAs($orphan)
            ->get('/kehadiran-siswa')
            ->assertOk()
            ->assertDontSee($w['b']['student']->full_name);

        $this->assertSame(0, $attendancePage->viewData('attendanceRecap')['Hadir']);
        $this->assertSame(0, $attendancePage->viewData('attendanceRecap')['Belum Diisi']);
        $this->assertSame(0, $attendancePage->viewData('attendanceWeekRecap')['Hadir']);

        // Akun siswa tanpa record Student tetap ter-scope ke rayon yang
        // ditetapkan padanya, sehingga profil teman se-rayonnya dapat dibuka.
        $this->actingAs($orphan)
            ->get("/students/{$w['b']['student']->id}")
            ->assertOk()
            ->assertSee($w['b']['student']->full_name)
            ->assertDontSee($w['a']['student']->full_name);
    }

    public function test_orphan_account_without_rayon_is_blocked_from_operational_and_personal_pages(): void
    {
        $w = $this->makeWorld();
        $orphan = User::factory()->create([
            'role' => 'student',
            'rayon_id' => null,
            'siswa_id' => null,
        ]);

        foreach ([
            '/dashboard',
            '/schedules',
            '/events',
            '/kehadiran-siswa',
            '/piket-rayon',
            "/students/{$w['a']['student']->id}",
        ] as $path) {
            $this->actingAs($orphan)->get($path)->assertForbidden();
            $this->assertNull(app(CurrentRayon::class)->id());
        }

        $this->assertFalse($orphan->student()->exists());

        $inactiveRayon = Rayon::create([
            'name' => 'Rayon Nonaktif',
            'code' => 'rayon-nonaktif-switch',
            'is_active' => false,
        ]);

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->post(route('rayon.switch'), ['rayon_id' => $inactiveRayon->id])
            ->assertSessionHasErrors('rayon_id')
            ->assertSessionHas('active_rayon_id', $w['rayonA']->id);
    }

    public function test_assign_rayon_rejects_ineligible_actors_targets_and_rayons(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $orphan = User::factory()->create([
            'role' => 'student',
            'rayon_id' => null,
            'siswa_id' => null,
        ]);
        $inactiveRayon = Rayon::create([
            'name' => 'Rayon Nonaktif',
            'code' => 'assign-nonaktif',
            'is_active' => false,
        ]);
        $linkedOnlyStudent = Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '900021',
            'full_name' => 'Siswa Tertaut Satu Arah',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);
        $linkedViaSiswaIdOnly = User::factory()->create([
            'role' => 'student',
            'rayon_id' => null,
            'siswa_id' => $linkedOnlyStudent->id,
        ]);
        $linkedViaUserIdStudent = Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '900022',
            'full_name' => 'Siswa Tertaut User',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);
        $linkedViaUserIdOnly = User::factory()->create([
            'role' => 'student',
            'rayon_id' => null,
            'siswa_id' => null,
        ]);
        $linkedViaUserIdStudent->update(['user_id' => $linkedViaUserIdOnly->id]);

        $passwordBefore = $orphan->password;
        $studentsBefore = Student::count();

        foreach ([$central, $w['adminA'], $w['a']['user']] as $actor) {
            $this->actingAs($actor)
                ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
                ->assertForbidden();
        }

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => 999999])
            ->assertSessionHasErrors('rayon_id');

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $inactiveRayon->id])
            ->assertSessionHasErrors('rayon_id');

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$w['a']['user']->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
            ->assertNotFound();

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$w['adminA']->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
            ->assertNotFound();

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$linkedViaSiswaIdOnly->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
            ->assertNotFound();

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$linkedViaUserIdOnly->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
            ->assertNotFound();

        $orphan->refresh();

        $this->assertNull($orphan->rayon_id);
        $this->assertSame($passwordBefore, $orphan->password);
        $this->assertSame('student', $orphan->role);
        $this->assertSame($studentsBefore, Student::count());

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
            ->assertRedirect();

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $w['rayonA']->id])
            ->assertNotFound();

        $this->assertSame($w['rayonB']->id, $orphan->fresh()->rayon_id);
        $this->assertSame($studentsBefore, Student::count());
    }

    public function test_super_admin_rayon_ui_create_edit_and_delete_flows(): void
    {
        $w = $this->makeWorld();

        $this->actingAs($w['superAdmin'])
            ->get('/rayons')
            ->assertOk()
            ->assertSee($w['rayonA']->name)
            ->assertSee($w['rayonB']->name)
            ->assertSee('Tambah Rayon');

        $this->actingAs($w['superAdmin'])
            ->post('/rayons', [
                'name' => 'Rayon UI Baru',
                'code' => 'rayon-ui-baru',
                'description' => 'Dibuat lewat UI.',
                'is_active' => '1',
            ])
            ->assertRedirect(route('rayons.index'));

        $rayon = Rayon::query()->where('code', 'rayon-ui-baru')->firstOrFail();

        $this->actingAs($w['superAdmin'])
            ->put("/rayons/{$rayon->id}", [
                'name' => 'Rayon UI Berubah',
                'code' => 'rayon-ui-lain',
                'description' => 'Ubah lewat UI.',
                'is_active' => '0',
            ])
            ->assertRedirect(route('rayons.index'));

        $rayon->refresh();

        $this->assertSame('Rayon UI Berubah', $rayon->name);
        $this->assertSame('rayon-ui-baru', $rayon->code);
        $this->assertFalse((bool) $rayon->is_active);

        $this->actingAs($w['superAdmin'])
            ->get('/rayons')
            ->assertOk()
            ->assertSee('Rayon UI Berubah')
            ->assertSee('Nonaktif');

        $this->actingAs($w['superAdmin'])
            ->from('/rayons')
            ->delete("/rayons/{$w['rayonA']->id}")
            ->assertSessionHasErrors('rayon');

        $this->assertStringContainsString(
            'Rayon masih memiliki data terkait dan tidak dapat dihapus',
            session('errors')->first('rayon')
        );

        $this->assertDatabaseHas('rayons', ['id' => $w['rayonA']->id]);

        $this->actingAs($w['superAdmin'])->delete("/rayons/{$rayon->id}")->assertRedirect(route('rayons.index'));

        $this->assertDatabaseMissing('rayons', ['id' => $rayon->id]);
    }

    public function test_orphan_assignment_ui_shows_only_eligible_accounts_to_super_admin(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $orphan = User::factory()->create([
            'role' => 'student',
            'rayon_id' => null,
            'siswa_id' => null,
            'name' => 'Akun Yatim Uji',
            'email' => 'yatim.uji@example.test',
        ]);
        $inactiveRayon = Rayon::create([
            'name' => 'Rayon Nonaktif Pilihan',
            'code' => 'nonaktif-pilihan',
            'is_active' => false,
        ]);

        $linkedStudent = Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '900031',
            'full_name' => 'Siswa Tertaut UI',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);
        $linkedViaSiswaId = User::factory()->create([
            'role' => 'student',
            'rayon_id' => $w['rayonA']->id,
            'siswa_id' => $linkedStudent->id,
            'name' => 'Akun Tertaut Siswa',
            'email' => 'tertut.siswa@example.test',
        ]);

        $page = $this->actingAs($w['superAdmin'])
            ->get('/users')
            ->assertOk()
            ->assertSee('Akun Siswa Belum Memiliki Rayon')
            ->assertSee($orphan->email)
            ->assertSee('Belum ditetapkan')
            ->assertSee('Tetapkan Rayon')
            ->assertDontSee($inactiveRayon->name);

        $this->assertSame(1, substr_count($page->getContent(), $orphan->email));
        $this->assertSame(0, substr_count($page->getContent(), $linkedViaSiswaId->email));

        $this->actingAs($central)
            ->get('/users')
            ->assertOk()
            ->assertDontSee('Akun Siswa Belum Memiliki Rayon')
            ->assertDontSee('Belum ditetapkan')
            ->assertDontSee('Tetapkan Rayon');

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
            ->assertRedirect();

        $this->actingAs($w['superAdmin'])
            ->get('/users')
            ->assertOk()
            ->assertSee('Tidak ada akun tanpa rayon yang menunggu penetapan.')
            ->assertDontSee('Belum ditetapkan');
    }

    public function test_account_management_ui_offers_creation_and_actions_according_to_hierarchy(): void
    {
        $w = $this->makeWorld();

        $this->actingAs($w['superAdmin'])->get('/users')
            ->assertOk()
            ->assertSee('Tambah Akun Pengguna')
            ->assertSee('>Super Admin<', false)
            ->assertDontSee('Reset Password')
            ->assertDontSee('Nonaktifkan');

        $this->actingAs($w['superAdmin'])->get(route('users.rayon', $w['rayonA']))
            ->assertOk()
            ->assertSee('Reset Password')
            ->assertSee('Nonaktifkan');

        $this->actingAs($w['superAdmin'])->post(route('users.store'), [
            'name' => 'Admin Baru UI',
            'email' => 'admin.baru@contoh.test',
            'username' => 'adminbaru',
            'nis' => '',
            'password' => 'password-aman-1',
            'role' => 'admin',
            'rayon_id' => $w['rayonB']->id,
        ])->assertRedirect(route('users.index'));

        $created = User::query()->where('email', 'admin.baru@contoh.test')->firstOrFail();

        $this->assertSame('admin', $created->role);
        $this->assertSame($w['rayonB']->id, $created->rayon_id);
        $this->assertTrue((bool) $created->must_change_password);

        $centralAdmin = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        $this->actingAs($centralAdmin)->get('/users')
            ->assertOk()
            ->assertSee('Tambah Akun Pengguna')
            ->assertDontSee('>Super Admin<', false)
            ->assertDontSee($w['superAdmin']->email);

        $this->actingAs($centralAdmin)->get(route('users.rayon', $w['rayonA']))
            ->assertOk()
            ->assertSee('Reset Password');

        $this->actingAs($w['adminA'])->get('/users')
            ->assertOk()
            ->assertSee($w['rayonA']->name)
            ->assertDontSee($w['rayonB']->name);

        $this->actingAs($w['a']['user'])->get('/users')->assertForbidden();
    }

    public function test_rayon_lists_are_grouped_by_parent_name(): void
    {
        $groupCisarua = RayonGroup::create(['name' => 'Cisarua']);
        $groupCiwaringin = RayonGroup::create(['name' => 'Ciwaringin']);

        Rayon::create(['name' => 'Cisarua 10', 'code' => 'cisarua-10', 'is_active' => true, 'rayon_group_id' => $groupCisarua->id]);
        Rayon::create(['name' => 'Cisarua 2', 'code' => 'cisarua-2', 'is_active' => true, 'rayon_group_id' => $groupCisarua->id]);
        Rayon::create(['name' => 'Cisarua 1', 'code' => 'cisarua-1', 'is_active' => true, 'rayon_group_id' => $groupCisarua->id]);
        Rayon::create(['name' => 'Ciwaringin 1', 'code' => 'ciwaringin-1', 'is_active' => true, 'rayon_group_id' => $groupCiwaringin->id]);

        $superAdmin = User::factory()->create(['role' => 'super_admin', 'rayon_id' => null]);

        $this->actingAs($superAdmin)->get('/rayons')
            ->assertOk()
            ->assertSee('<details class="rayon-group">', false)
            ->assertSeeInOrder(['Cisarua', 'Cisarua 1', 'Cisarua 2', 'Cisarua 10', 'Ciwaringin', 'Ciwaringin 1']);

        $this->actingAs($superAdmin)->get('/dashboard')
            ->assertOk()
            ->assertSee('<optgroup label="Cisarua">', false)
            ->assertSee('<optgroup label="Ciwaringin">', false)
            ->assertSeeInOrder(['Cisarua 1', 'Cisarua 2', 'Cisarua 10', 'Ciwaringin 1']);
    }

    public function test_rayons_are_sorted_naturally_by_name_length(): void
    {
        Rayon::create(['name' => 'Cisarua 10', 'code' => 'cisarua-10', 'is_active' => true]);
        Rayon::create(['name' => 'Cisarua 5', 'code' => 'cisarua-5x', 'is_active' => true]);
        Rayon::create(['name' => 'Cisarua 1', 'code' => 'cisarua-1', 'is_active' => true]);

        $superAdmin = User::factory()->create(['role' => 'super_admin', 'rayon_id' => null]);

        $this->actingAs($superAdmin)->get('/rayons')
            ->assertOk()
            ->assertSeeInOrder(['Cisarua 1', 'Cisarua 5', 'Cisarua 10']);

        $this->actingAs($superAdmin)->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['Cisarua 1', 'Cisarua 5', 'Cisarua 10']);
    }

    public function test_kelola_akun_rayon_navigation_scopes_counts_search_and_pagination(): void
    {
        $w = $this->makeWorld();

        $inactiveUser = User::factory()->create([
            'role' => 'student',
            'rayon_id' => $w['rayonA']->id,
            'name' => 'Akun Nonaktif QA',
            'email' => 'nonaktif-qa@example.test',
            'nis' => '810001',
            'account_status' => 'Dinonaktifkan',
        ]);

        $linkedOnlyStudent = Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '810002',
            'full_name' => 'Siswa Tertaut SiswaId',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);
        User::factory()->create([
            'role' => 'student',
            'rayon_id' => $w['rayonA']->id,
            'siswa_id' => $linkedOnlyStudent->id,
            'name' => 'Akun SiswaId QA',
            'email' => 'siswaid-qa@example.test',
            'nis' => '810002',
            'account_status' => 'Aktif',
        ]);

        Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '810003',
            'full_name' => 'Siswa Tanpa Akun QA',
            'class_level' => 'X',
            'rombel' => 'PPLG X-1',
            'major' => 'PPLG',
        ]);

        for ($i = 1; $i <= 9; $i++) {
            User::factory()->create([
                'role' => 'student',
                'rayon_id' => $w['rayonA']->id,
                'name' => 'Akun Halaman '.$i,
                'email' => 'halaman'.$i.'@example.test',
                'nis' => '81001'.$i,
            ]);
        }

        $orphan = User::factory()->create([
            'role' => 'student',
            'rayon_id' => null,
            'siswa_id' => null,
            'name' => 'Akun Orphan QA',
            'email' => 'orphan-qa@example.test',
        ]);

        // Super Admin: halaman utama menampilkan kartu rayon dengan
        // hitungan yang sesuai data aktual, bukan daftar akun.
        $mainPage = $this->actingAs($w['superAdmin'])
            ->get('/users')
            ->assertOk()
            ->assertSee($w['rayonA']->name)
            ->assertSee($w['rayonB']->name)
            ->assertDontSee('Akun Nonaktif QA');

        $cardA = $mainPage->viewData('ungroupedRayons')->firstWhere('code', 'rayon-a');
        $this->assertSame(12, $cardA->student_accounts_count);
        $this->assertSame(11, $cardA->active_student_accounts_count);
        $this->assertSame(1, $cardA->inactive_student_accounts_count);
        $this->assertSame(1, $cardA->students_without_account_count);

        // Admin Rayon: hanya rayonnya sendiri di halaman utama.
        $this->actingAs($w['adminA'])
            ->get('/users')
            ->assertOk()
            ->assertSee($w['rayonA']->name)
            ->assertDontSee($w['rayonB']->name);

        // URL rayon lain ditolak backend, termasuk dengan parameter pencarian.
        $this->actingAs($w['adminA'])
            ->get(route('users.rayon', $w['rayonB']))
            ->assertNotFound();

        $this->actingAs($w['adminA'])
            ->get(route('users.rayon', $w['rayonB']).'?q=Siswa')
            ->assertNotFound();

        // Halaman rayon sendiri: hanya akun rayon tersebut, orphan tidak ikut.
        $this->actingAs($w['adminA'])
            ->get(route('users.rayon', $w['rayonA']))
            ->assertOk()
            ->assertSee('Akun Nonaktif QA')
            ->assertSee('Akun SiswaId QA')
            ->assertDontSee($w['b']['user']->name)
            ->assertDontSee('Akun Orphan QA');

        $this->actingAs($w['superAdmin'])
            ->get(route('users.rayon', $w['rayonB']))
            ->assertOk()
            ->assertSee($w['b']['user']->name)
            ->assertDontSee('Akun Nonaktif QA');

        // Pencarian bekerja khusus pada rayon yang dibuka.
        $this->actingAs($w['adminA'])
            ->get(route('users.rayon', $w['rayonA']).'?q=Nonaktif')
            ->assertOk()
            ->assertSee('Akun Nonaktif QA')
            ->assertDontSee('Akun SiswaId QA');

        // Pagination bekerja pada daftar per rayon.
        $pageOne = $this->actingAs($w['adminA'])
            ->get(route('users.rayon', $w['rayonA']))
            ->assertOk();

        $this->assertSame(13, $pageOne->viewData('users')->total());
        $this->assertTrue($pageOne->viewData('users')->hasPages());

        $this->actingAs($w['adminA'])
            ->get(route('users.rayon', $w['rayonA']).'?page=2')
            ->assertOk()
            ->assertViewHas('users', fn ($users) => $users->count() === 3);

        // Siswa tetap tidak memiliki akses Kelola Akun.
        $this->actingAs($w['a']['user'])->get('/users')->assertForbidden();
        $this->actingAs($w['a']['user'])->get(route('users.rayon', $w['rayonA']))->assertForbidden();
    }

    public function test_kelola_akun_group_hierarchy_scopes_and_seeder(): void
    {
        $w = $this->makeWorld();

        $groupCisarua = RayonGroup::create(['name' => 'Cisarua']);
        $groupWikrama = RayonGroup::create(['name' => 'Wikrama']);

        $cisarua1 = Rayon::create(['name' => 'Cisarua 1', 'code' => 'hier-cisarua-1', 'is_active' => true, 'rayon_group_id' => $groupCisarua->id]);
        $cisarua5 = Rayon::create(['name' => 'Cisarua 5', 'code' => 'hier-cisarua-5', 'is_active' => true, 'rayon_group_id' => $groupCisarua->id]);
        $wikrama1 = Rayon::create(['name' => 'Wikrama 1', 'code' => 'hier-wikrama-1', 'is_active' => true, 'rayon_group_id' => $groupWikrama->id]);
        $polos = Rayon::create(['name' => 'Polos', 'code' => 'hier-polos', 'is_active' => true]);

        $studentCisarua1 = User::factory()->create([
            'role' => 'student', 'rayon_id' => $cisarua1->id,
            'name' => 'Siswa Cisarua Satu', 'email' => 'cisarua1@example.test',
        ]);
        $studentCisarua5 = User::factory()->create([
            'role' => 'student', 'rayon_id' => $cisarua5->id,
            'name' => 'Siswa Cisarua Lima', 'email' => 'cisarua5@example.test',
            'account_status' => 'Dinonaktifkan',
        ]);

        $adminCisarua1 = User::factory()->create(['role' => 'admin', 'rayon_id' => $cisarua1->id]);

        // Super Admin: halaman utama menampilkan kelompok, bukan akun.
        $main = $this->actingAs($w['superAdmin'])
            ->get('/users')
            ->assertOk()
            ->assertSee('Cisarua')
            ->assertSee('Wikrama')
            ->assertSee('Polos')
            ->assertDontSee('Siswa Cisarua Satu')
            ->assertDontSee('Siswa Cisarua Lima');

        $groupCard = $main->viewData('groups')->firstWhere('name', 'Cisarua');
        $this->assertNotNull($groupCard);
        $this->assertSame(2, $groupCard->rayons->count());

        // Halaman kelompok: hanya rayon anggota kelompok tersebut.
        $this->actingAs($w['superAdmin'])
            ->get(route('users.group', $groupCisarua))
            ->assertOk()
            ->assertSee('Cisarua 1')
            ->assertSee('Cisarua 5')
            ->assertDontSee('Belum Memiliki Akun')
            ->assertDontSee('href="'.route('users.rayon', $wikrama1).'"', false);

        // Halaman rayon: breadcrumb kelompok, akun rayon itu saja.
        $this->actingAs($w['superAdmin'])
            ->get(route('users.rayon', $cisarua5))
            ->assertOk()
            ->assertSee('Cisarua')
            ->assertSee('Siswa Cisarua Lima')
            ->assertDontSee('Siswa Cisarua Satu');

        // Admin Pusat: tetap melihat semua kelompok.
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $this->actingAs($central)
            ->get('/users')
            ->assertOk()
            ->assertSee('Cisarua')
            ->assertSee('Wikrama');

        // Admin Rayon: hanya kelompok dan rayon miliknya; URL kelompok
        // atau rayon lain ditolak backend.
        $this->actingAs($adminCisarua1)
            ->get('/users')
            ->assertOk()
            ->assertSee('Cisarua')
            ->assertDontSee('Wikrama');

        $this->actingAs($adminCisarua1)
            ->get(route('users.group', $groupCisarua))
            ->assertOk()
            ->assertSee('Cisarua 1')
            ->assertDontSee('Cisarua 5');

        $this->actingAs($adminCisarua1)
            ->get(route('users.group', $groupWikrama))
            ->assertNotFound();

        $this->actingAs($adminCisarua1)
            ->get(route('users.rayon', $cisarua5))
            ->assertNotFound();

        $this->actingAs($adminCisarua1)
            ->get(route('users.rayon', $cisarua1))
            ->assertOk()
            ->assertSee('Siswa Cisarua Satu')
            ->assertDontSee('Siswa Cisarua Lima');

        // Siswa tetap tidak memiliki akses.
        $this->actingAs($studentCisarua1)->get('/users')->assertForbidden();
        $this->actingAs($studentCisarua1)->get(route('users.group', $groupCisarua))->assertForbidden();

        // Akun operator global tetap terkelola Super Admin dari halaman utama.
        $this->actingAs($w['superAdmin'])
            ->get('/users')
            ->assertOk()
            ->assertSee('Akun Operator Global')
            ->assertSee($w['superAdmin']->email);

        $this->actingAs($central)
            ->get('/users')
            ->assertOk()
            ->assertDontSee('Akun Operator Global');

        // Seeder: idempoten dan hanya mengelompokkan nama berpola angka.
        Rayon::create(['name' => 'Cisarua 10', 'code' => 'hier-cisarua-10', 'is_active' => true]);
        Rayon::create(['name' => 'Tajur 2', 'code' => 'hier-tajur-2', 'is_active' => true]);

        $this->seed(RayonGroupSeeder::class);
        $this->seed(RayonGroupSeeder::class);

        $this->assertSame('Cisarua', $cisarua1->fresh()->rayonGroup->name);
        $this->assertSame('Cisarua', Rayon::query()->where('code', 'hier-cisarua-10')->firstOrFail()->rayonGroup->name);
        $this->assertSame('Tajur', Rayon::query()->where('code', 'hier-tajur-2')->firstOrFail()->rayonGroup->name);
        $this->assertNull($polos->fresh()->rayon_group_id);
        $this->assertSame(3, RayonGroup::count());

        // Struktur skema pada database pengujian.
        $this->assertTrue(Schema::hasTable('rayon_groups'));
        $this->assertTrue(Schema::hasColumn('rayons', 'rayon_group_id'));
    }

    public function test_kelola_akun_group_cards_show_only_group_name_and_navigate(): void
    {
        $w = $this->makeWorld();

        $group = RayonGroup::create(['name' => 'Cisarua']);
        $rayon = Rayon::create([
            'name' => 'Cisarua 9', 'code' => 'ringkas-cisarua-9',
            'is_active' => true, 'rayon_group_id' => $group->id,
        ]);
        User::factory()->create([
            'role' => 'student', 'rayon_id' => $rayon->id,
            'name' => 'Siswa Ringkas QA', 'email' => 'ringkas@example.test',
            'account_status' => 'Dinonaktifkan',
        ]);

        $this->actingAs($w['superAdmin'])
            ->get('/users')
            ->assertOk()
            ->assertSee('Cisarua')
            ->assertDontSee('Jumlah Rayon')
            ->assertDontSee('Siswa Ringkas QA');

        $this->actingAs($w['superAdmin'])
            ->get(route('users.group', $group))
            ->assertOk()
            ->assertSee('Cisarua 9')
            ->assertDontSee('Siswa Ringkas QA');

        $this->actingAs($w['superAdmin'])
            ->get(route('users.rayon', $rayon))
            ->assertOk()
            ->assertSee('Siswa Ringkas QA');
    }

    public function test_student_account_picker_search_scopes_limits_and_creation(): void
    {
        $w = $this->makeWorld();

        $makeStudent = function (string $nis, string $name) use ($w) {
            return Student::create([
                'rayon_id' => $w['rayonA']->id, 'nis' => $nis, 'full_name' => $name,
                'class_level' => 'XI', 'rombel' => 'PPLG XI-1', 'major' => 'PPLG',
            ]);
        };

        $studentOne = $makeStudent('850001', 'Cari Siswa Satu');
        $studentThree = $makeStudent('850003', 'Cari Siswa Tiga');
        $studentOtherRayon = Student::create([
            'rayon_id' => $w['rayonB']->id, 'nis' => '850099', 'full_name' => 'Cari Siswa Beda',
            'class_level' => 'XI', 'rombel' => 'PPLG XI-1', 'major' => 'PPLG',
        ]);

        for ($i = 1; $i <= 9; $i++) {
            $makeStudent('85010'.$i, 'Batas Cari '.$i);
        }

        // Pencarian nama dan NIS oleh admin rayon hanya pada rayonnya.
        $this->actingAs($w['adminA'])
            ->getJson('/users/student-search?q=Cari%20Siswa%20Satu')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $studentOne->id,
                'full_name' => 'Cari Siswa Satu',
                'nis' => '850001',
                'rayon_name' => $w['rayonA']->name,
                'has_account' => false,
            ])
            ->assertJsonMissing(['full_name' => 'Cari Siswa Beda']);

        $this->actingAs($w['adminA'])
            ->getJson('/users/student-search?q=850001')
            ->assertOk()
            ->assertJsonFragment(['full_name' => 'Cari Siswa Satu']);

        // Hasil pencarian dibatasi delapan.
        $limited = $this->actingAs($w['adminA'])
            ->getJson('/users/student-search?q=Batas%20Cari')
            ->assertOk();
        $this->assertCount(8, $limited->json());

        // Operator global mencari lintas rayon sesuai cakupan globalnya.
        $this->actingAs($w['superAdmin'])
            ->getJson('/users/student-search?q=Cari%20Siswa%20Beda')
            ->assertOk()
            ->assertJsonFragment(['nis' => '850099']);

        // Siswa tidak dapat mengakses endpoint pencarian.
        $this->actingAs($w['a']['user'])
            ->getJson('/users/student-search?q=Cari')
            ->assertForbidden();

        $studentCountBefore = Student::count();

        // Pembuatan akun dari siswa terpilih: identitas diambil dari
        // record Student, input nama/NIS/rayon dari browser diabaikan.
        $this->actingAs($w['adminA'])
            ->post('/users', [
                'role' => 'student',
                'student_id' => $studentOne->id,
                'name' => 'Nama Jahat',
                'nis' => '999999',
                'rayon_id' => $w['rayonB']->id,
                'email' => 'satu-baru@example.test',
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.rayon', $w['rayonA']));

        $created = User::query()->where('email', 'satu-baru@example.test')->firstOrFail();
        $this->assertSame('Cari Siswa Satu', $created->name);
        $this->assertSame('850001', $created->nis);
        $this->assertSame($studentOne->id, $created->siswa_id);
        $this->assertSame($w['rayonA']->id, $created->rayon_id);
        $this->assertSame('student', $created->role);
        $this->assertTrue(Hash::check('rahasia123', $created->password));
        $this->assertSame($created->id, $studentOne->fresh()->user_id);
        $this->assertSame($studentCountBefore, Student::count());

        // Akun kedua untuk siswa yang sama ditolak.
        $this->actingAs($w['adminA'])
            ->post('/users', [
                'role' => 'student',
                'student_id' => $studentOne->id,
                'email' => 'satu-kedua@example.test',
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('student_id');

        $this->assertDatabaseMissing('users', ['email' => 'satu-kedua@example.test']);

        // Manipulasi ID siswa rayon lain dan ID tidak ada ditolak.
        $this->actingAs($w['adminA'])
            ->post('/users', [
                'role' => 'student',
                'student_id' => $studentOtherRayon->id,
                'email' => 'beda@example.test',
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('student_id');

        $this->assertDatabaseMissing('users', ['email' => 'beda@example.test']);

        $this->actingAs($w['superAdmin'])
            ->post('/users', [
                'role' => 'student',
                'student_id' => 999999999,
                'email' => 'hantu@example.test',
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('student_id');

        $this->assertDatabaseMissing('users', ['email' => 'hantu@example.test']);

        // Pembuatan akun siswa tetap wajib password.
        $this->actingAs($w['adminA'])
            ->post('/users', [
                'role' => 'student',
                'student_id' => $studentThree->id,
                'email' => 'tiga@example.test',
            ])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'tiga@example.test']);
    }

    public function test_student_account_creation_from_rayon_page_scopes_and_stays_on_page(): void
    {
        $w = $this->makeWorld();

        $studentA = Student::create([
            'rayon_id' => $w['rayonA']->id, 'nis' => '860001', 'full_name' => 'Siswa Halaman Rayon',
            'class_level' => 'XI', 'rombel' => 'PPLG XI-1', 'major' => 'PPLG',
        ]);
        $studentB = Student::create([
            'rayon_id' => $w['rayonB']->id, 'nis' => '860002', 'full_name' => 'Siswa Rayon Halaman B',
            'class_level' => 'XI', 'rombel' => 'PPLG XI-1', 'major' => 'PPLG',
        ]);

        // Tombol dan pencarian pada halaman rayon ter-scope ke rayon itu.
        $this->actingAs($w['adminA'])
            ->get(route('users.rayon', $w['rayonA']))
            ->assertOk()
            ->assertSee('Tambah Akun Siswa');

        $this->actingAs($w['superAdmin'])
            ->getJson('/users/student-search?q=Siswa%20Halaman&rayon_id='.$w['rayonA']->id)
            ->assertOk()
            ->assertJsonFragment(['full_name' => 'Siswa Halaman Rayon'])
            ->assertJsonMissing(['full_name' => 'Siswa Rayon Halaman B']);

        $scopedOut = $this->actingAs($w['adminA'])
            ->getJson('/users/student-search?q=Siswa&rayon_id='.$w['rayonB']->id)
            ->assertOk();

        $this->assertSame([], $scopedOut->json());

        $studentCountBefore = Student::count();

        // Super Admin membuat akun langsung dari halaman rayon A.
        $this->actingAs($w['superAdmin'])
            ->post(route('users.rayon.storeStudent', $w['rayonA']), [
                'student_id' => $studentA->id,
                'name' => 'Nama Jahat',
                'rayon_id' => $w['rayonB']->id,
                'email' => 'halaman-rayon@example.test',
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.rayon', $w['rayonA']));

        $created = User::query()->where('email', 'halaman-rayon@example.test')->firstOrFail();
        $this->assertSame('Siswa Halaman Rayon', $created->name);
        $this->assertSame('860001', $created->nis);
        $this->assertSame('student', $created->role);
        $this->assertSame($studentA->id, $created->siswa_id);
        $this->assertSame($w['rayonA']->id, $created->rayon_id);
        $this->assertSame($created->id, $studentA->fresh()->user_id);
        $this->assertSame($studentCountBefore, Student::count());

        // Akun baru langsung terlihat pada halaman rayon yang sama.
        $this->actingAs($w['superAdmin'])
            ->get(route('users.rayon', $w['rayonA']))
            ->assertOk()
            ->assertSee('halaman-rayon@example.test');

        // Admin Pusat membuat akun dari halaman rayon B sesuai cakupan globalnya.
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $this->actingAs($central)
            ->post(route('users.rayon.storeStudent', $w['rayonB']), [
                'student_id' => $studentB->id,
                'email' => 'halaman-b@example.test',
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.rayon', $w['rayonB']));

        $this->assertDatabaseHas('users', ['email' => 'halaman-b@example.test', 'siswa_id' => $studentB->id]);

        // Admin Rayon dilarang membuat akun melalui halaman rayon lain.
        $this->actingAs($w['adminA'])
            ->post(route('users.rayon.storeStudent', $w['rayonB']), [
                'student_id' => $studentB->id,
                'email' => 'curi-b@example.test',
                'password' => 'rahasia123',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'curi-b@example.test']);

        // Student ID dari rayon lain pada route rayon ini ditolak validasi.
        $otherStudent = Student::create([
            'rayon_id' => $w['rayonB']->id, 'nis' => '860003', 'full_name' => 'Siswa Manipulasi B',
            'class_level' => 'XI', 'rombel' => 'PPLG XI-1', 'major' => 'PPLG',
        ]);

        $this->actingAs($w['superAdmin'])
            ->post(route('users.rayon.storeStudent', $w['rayonA']), [
                'student_id' => $otherStudent->id,
                'email' => 'manipulasi@example.test',
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('student_id');

        $this->assertDatabaseMissing('users', ['email' => 'manipulasi@example.test']);

        // ID palsu dan siswa berakun ditolak.
        $this->actingAs($w['superAdmin'])
            ->post(route('users.rayon.storeStudent', $w['rayonA']), [
                'student_id' => 999999999,
                'email' => 'hantu2@example.test',
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('student_id');

        $this->actingAs($w['superAdmin'])
            ->post(route('users.rayon.storeStudent', $w['rayonA']), [
                'student_id' => $studentA->id,
                'email' => 'kedua@example.test',
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('student_id');

        $this->assertDatabaseMissing('users', ['email' => 'kedua@example.test']);

        // Siswa tidak dapat mengakses fitur ini.
        $this->actingAs($w['a']['user'])
            ->post(route('users.rayon.storeStudent', $w['rayonA']), [
                'student_id' => $studentA->id,
                'email' => 'siswa-coba@example.test',
                'password' => 'rahasia123',
            ])
            ->assertForbidden();
    }

    public function test_role_matrix_restricted_admin_pages_switcher_and_downloads(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        // Manajemen rayon khusus Super Admin.
        $this->actingAs($central)->get('/rayons')->assertForbidden();
        $this->actingAs($w['adminA'])->get('/rayons')->assertForbidden();
        $this->actingAs($w['a']['user'])->get('/rayons')->assertForbidden();

        // Rayon picker hanya untuk operator global.
        $this->actingAs($w['adminA'])
            ->post('/rayon/switch', ['rayon_id' => $w['rayonB']->id])
            ->assertForbidden();
        $this->actingAs($w['a']['user'])
            ->post('/rayon/switch', ['rayon_id' => $w['rayonB']->id])
            ->assertForbidden();

        // Export kehadiran khusus pengelola.
        $this->actingAs($w['a']['user'])->get('/kehadiran-siswa/export')->assertForbidden();

        // Siswa tidak dapat mengubah status pelaksanaan piket.
        $this->actingAs($w['a']['user'])
            ->put("/duty-executions/{$w['a']['execution']->id}", [
                'status' => 'Izin',
                'notes' => 'Manipulasi siswa',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('duty_executions', ['id' => $w['a']['execution']->id, 'status' => 'Sudah Piket']);

        // Download dan banner lintas rayon ditolak untuk semua role non-pemilik.
        $this->actingAs($w['a']['user'])
            ->get("/schedules/{$w['b']['schedule']->id}/download")
            ->assertNotFound();
        $this->actingAs($w['adminA'])
            ->get("/schedules/{$w['b']['schedule']->id}/download")
            ->assertNotFound();
        $this->actingAs($w['a']['user'])
            ->get("/events/{$w['b']['event']->id}/banner")
            ->assertNotFound();

        // Download dalam rayon yang sama tetap berfungsi untuk siswa.
        Storage::fake('local');
        $ownSchedule = Schedule::create([
            'rayon_id' => $w['rayonA']->id,
            'rombel' => 'PPLG XI-1',
            'title' => 'Jadwal Unduhan A',
            'uploaded_by' => $w['adminA']->id,
            'file_path' => 'schedules/jadwal-a.xlsx',
            'file_name' => 'jadwal-a.xlsx',
        ]);
        Storage::disk('local')->put('schedules/jadwal-a.xlsx', 'isi-jadwal');

        $download = $this->actingAs($w['a']['user'])
            ->get("/schedules/{$ownSchedule->id}/download")
            ->assertOk();

        $this->assertStringContainsString('isi-jadwal', $download->streamedContent());
    }

    public function test_super_admin_can_edit_student_account_from_account_management(): void
    {
        $w = $this->makeWorld();
        $studentUser = $w['a']['user'];

        $this->actingAs($w['superAdmin'])->get(route('users.rayon', $w['rayonA']))
            ->assertOk()
            ->assertSee('action="'.route('users.update', $studentUser).'"', false);

        $this->actingAs($w['superAdmin'])->put(route('users.update', $studentUser), [
            'name' => 'Siswa Diganti Nama',
            'email' => 'siswa.diganti@contoh.test',
            'username' => $studentUser->username,
            'nis' => $studentUser->nis,
        ])->assertRedirect(route('users.index'));

        $studentUser->refresh();

        $this->assertSame('Siswa Diganti Nama', $studentUser->name);
        $this->assertSame('siswa.diganti@contoh.test', $studentUser->email);
        $this->assertSame('student', $studentUser->role);
        $this->assertSame($w['rayonA']->id, $studentUser->rayon_id);

        $centralAdmin = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        $this->actingAs($centralAdmin)->get(route('users.rayon', $w['rayonA']))
            ->assertOk()
            ->assertDontSee('action="'.route('users.update', $studentUser).'"', false);

        $this->actingAs($centralAdmin)->put(route('users.update', $studentUser), [
            'name' => 'Tidak Boleh Berubah',
            'email' => 'tidak.boleh@contoh.test',
            'username' => $studentUser->username,
            'nis' => $studentUser->nis,
        ])->assertNotFound();

        $this->assertSame('Siswa Diganti Nama', $studentUser->refresh()->name);
    }

    public function test_rayon_switcher_groups_by_relation_not_name_derivation(): void
    {
        $groupAlpha = RayonGroup::create(['name' => 'Alpha']);
        $groupZeta = RayonGroup::create(['name' => 'Zeta']);

        // Nama rayon sengaja berlawanan dengan kelompoknya: tebakan dari
        // kata pertama nama akan mengelompokkannya secara salah.
        $zebra = Rayon::create(['name' => 'Zebra 1', 'code' => 'switch-zebra-1', 'is_active' => true, 'rayon_group_id' => $groupAlpha->id]);
        $alphaNine = Rayon::create(['name' => 'Alpha 9', 'code' => 'switch-alpha-9', 'is_active' => true, 'rayon_group_id' => $groupZeta->id]);
        Rayon::create(['name' => 'Polos', 'code' => 'switch-polos', 'is_active' => true]);
        Rayon::create(['name' => 'Zebra Nonaktif', 'code' => 'switch-zebra-off', 'is_active' => false, 'rayon_group_id' => $groupAlpha->id]);

        $superAdmin = User::factory()->create(['role' => 'super_admin', 'rayon_id' => null]);

        $this->actingAs($superAdmin)
            ->withSession(['active_rayon_id' => $zebra->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('<optgroup label="Alpha">', false)
            ->assertSee('<optgroup label="Zeta">', false)
            ->assertSee('<optgroup label="Rayon Lainnya">', false)
            ->assertSeeInOrder(['Zebra 1', 'Alpha 9', 'Polos'])
            ->assertSee('value="'.$zebra->id.'" selected', false)
            ->assertDontSee('Zebra Nonaktif');

        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        $this->actingAs($central)
            ->withSession(['active_rayon_id' => $alphaNine->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('<optgroup label="Alpha">', false)
            ->assertSeeInOrder(['Zebra 1', 'Alpha 9', 'Polos'])
            ->assertSee('value="'.$alphaNine->id.'" selected', false);

        // Pergantian rayon tetap memperbarui session konteks.
        $this->actingAs($superAdmin)
            ->post('/rayon/switch', ['rayon_id' => $alphaNine->id])
            ->assertRedirect()
            ->assertSessionHas('active_rayon_id', $alphaNine->id);

        $w = $this->makeWorld();

        $this->actingAs($w['adminA'])
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('<select id="active-rayon"', false);

        $this->actingAs($w['a']['user'])
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('<select id="active-rayon"', false);
    }

    public function test_global_operator_falls_back_when_selected_rayon_inactive_or_missing(): void
    {
        $w = $this->makeWorld();
        $inactiveRayon = Rayon::create(['name' => 'Rayon Nonaktif Fallback', 'code' => 'fallback-nonaktif', 'is_active' => false]);
        $firstActiveId = Rayon::query()->where('is_active', true)->orderBy('id')->value('id');

        // Pilihan yang valid tetap dipakai apa adanya.
        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSessionHas('active_rayon_id', $w['rayonB']->id);

        $this->assertSame($w['rayonB']->id, app(CurrentRayon::class)->id());

        // Pilihan ke rayon nonaktif: jatuh ke rayon aktif pertama dan
        // session diperbarui agar konteks tidak valid tidak terus dipakai.
        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $inactiveRayon->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSessionHas('active_rayon_id', $firstActiveId);

        $this->assertSame($firstActiveId, app(CurrentRayon::class)->id());

        // ID yang tidak ditemukan: fallback yang sama.
        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => 999999999])
            ->get('/dashboard')
            ->assertOk()
            ->assertSessionHas('active_rayon_id', $firstActiveId);

        $this->assertSame($firstActiveId, app(CurrentRayon::class)->id());

        // Admin Pusat memperoleh fallback yang sama, tanpa pernah
        // diarahkan ke rayon nonaktif mana pun.
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $this->actingAs($central)
            ->withSession(['active_rayon_id' => $inactiveRayon->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSessionHas('active_rayon_id', $firstActiveId);

        // Admin rayon yang rayonnya sendiri nonaktif tetap ditolak,
        // sama seperti siswa pada konteks tidak valid.
        $inactiveAdmin = User::factory()->create(['role' => 'admin', 'rayon_id' => $inactiveRayon->id]);
        $this->actingAs($inactiveAdmin)->get('/dashboard')->assertForbidden();

        $inactiveStudentUser = User::factory()->create([
            'role' => 'student', 'rayon_id' => $inactiveRayon->id, 'nis' => '899001',
        ]);
        Student::create([
            'rayon_id' => $inactiveRayon->id, 'user_id' => $inactiveStudentUser->id,
            'nis' => '899001', 'full_name' => 'Siswa Rayon Nonaktif',
            'class_level' => 'XI', 'rombel' => 'PPLG XI-1', 'major' => 'PPLG',
        ]);
        $inactiveStudentUser->update(['siswa_id' => Student::query()->where('nis', '899001')->value('id')]);

        $this->actingAs($inactiveStudentUser)->get('/dashboard')->assertForbidden();

        // Tanpa rayon aktif sama sekali: tetap ditolak tanpa konteks palsu.
        Rayon::query()->update(['is_active' => false]);

        $this->actingAs($w['superAdmin'])->get('/dashboard')->assertForbidden();
    }

    public function test_rayon_switcher_is_visible_to_global_operators_and_switches_context(): void
    {
        $w = $this->makeWorld();

        $this->actingAs($w['superAdmin'])->get('/dashboard')
            ->assertOk()
            ->assertSee('Rayon Aktif')
            ->assertSee('name="rayon_id"', false)
            ->assertSee(route('rayon.switch'), false);

        $this->actingAs($w['superAdmin'])
            ->post(route('rayon.switch'), ['rayon_id' => $w['rayonB']->id])
            ->assertRedirect()
            ->assertSessionHas('success', 'Rayon aktif berhasil diubah ke Rayon B.')
            ->assertSessionHas('active_rayon_id', $w['rayonB']->id);

        $this->actingAs($w['superAdmin'])->get('/dashboard')
            ->assertOk()
            ->assertSee('<option value="'.$w['rayonB']->id.'" selected>Rayon B</option>', false);

        $this->actingAs($w['superAdmin'])->get('/students')
            ->assertOk()
            ->assertSee($w['b']['student']->full_name)
            ->assertDontSee($w['a']['student']->full_name);

        $inactiveRayon = Rayon::create([
            'name' => 'Rayon Nonaktif Switcher',
            'code' => 'rayon-nonaktif-switcher',
            'is_active' => false,
        ]);

        $this->actingAs($w['superAdmin'])
            ->post(route('rayon.switch'), ['rayon_id' => $inactiveRayon->id])
            ->assertSessionHasErrors('rayon_id')
            ->assertSessionHas('active_rayon_id', $w['rayonB']->id);

        $centralAdmin = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        $this->actingAs($centralAdmin)->get('/dashboard')
            ->assertOk()
            ->assertSee('Rayon Aktif')
            ->assertSee('name="rayon_id"', false);

        $this->actingAs($centralAdmin)
            ->post(route('rayon.switch'), ['rayon_id' => $w['rayonA']->id])
            ->assertRedirect()
            ->assertSessionHas('active_rayon_id', $w['rayonA']->id);

        $this->actingAs($centralAdmin)->get('/students')
            ->assertOk()
            ->assertSee($w['a']['student']->full_name)
            ->assertDontSee($w['b']['student']->full_name);
    }

    public function test_rayon_switcher_is_hidden_from_rayon_admin_and_student(): void
    {
        $w = $this->makeWorld();

        $this->actingAs($w['adminA'])->get('/dashboard')
            ->assertOk()
            ->assertSee('Rayon A')
            ->assertDontSee('Rayon Aktif')
            ->assertDontSee('name="rayon_id"', false);

        $this->actingAs($w['a']['user'])->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Rayon Aktif')
            ->assertDontSee('name="rayon_id"', false);
    }

    public function test_create_super_admin_command_provisions_first_super_admin_only(): void
    {
        $studentsBefore = Student::count();

        $this->artisan('app:create-super-admin')
            ->expectsQuestion('Nama Super Admin', 'Super Admin Utama')
            ->expectsQuestion('Email', 'super.utama@example.test')
            ->expectsQuestion('Username', 'superutama')
            ->expectsQuestion('Password', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(0);

        $superAdmin = User::query()->where('email', 'super.utama@example.test')->firstOrFail();

        $this->assertSame('super_admin', $superAdmin->role);
        $this->assertNull($superAdmin->rayon_id);
        $this->assertNull($superAdmin->siswa_id);
        $this->assertTrue((bool) $superAdmin->must_change_password);
        $this->assertTrue(Hash::check('password123', $superAdmin->password));
        $this->assertSame($studentsBefore, Student::count());
        $this->assertFalse($superAdmin->student()->exists());

        $this->artisan('app:create-super-admin')->assertExitCode(1);

        $this->assertSame(1, User::query()->where('role', 'super_admin')->count());

        $this->post('/login', [
            'login' => 'super.utama@example.test',
            'password' => 'password123',
        ])->assertRedirect('/password');
    }

    public function test_create_super_admin_command_rejects_duplicates_and_password_mismatch(): void
    {
        User::factory()->create([
            'email' => 'dup@example.test',
            'username' => 'dupuser',
        ]);

        $usersBefore = User::count();
        $studentsBefore = Student::count();

        $this->artisan('app:create-super-admin')
            ->expectsQuestion('Nama Super Admin', 'Calon Super')
            ->expectsQuestion('Email', 'dup@example.test')
            ->expectsQuestion('Username', 'calonsuper')
            ->expectsQuestion('Password', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(1);

        $this->artisan('app:create-super-admin')
            ->expectsQuestion('Nama Super Admin', 'Calon Super')
            ->expectsQuestion('Email', 'calon.super@example.test')
            ->expectsQuestion('Username', 'dupuser')
            ->expectsQuestion('Password', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(1);

        $this->artisan('app:create-super-admin')
            ->expectsQuestion('Nama Super Admin', 'Calon Super')
            ->expectsQuestion('Email', 'calon.super@example.test')
            ->expectsQuestion('Username', 'calonsuper')
            ->expectsQuestion('Password', 'password123')
            ->expectsQuestion('Konfirmasi password', 'passwordbeda')
            ->assertExitCode(1);

        $this->assertSame($usersBefore, User::count());
        $this->assertSame($studentsBefore, Student::count());
        $this->assertSame(0, User::query()->where('role', 'super_admin')->count());
    }

    public function test_create_super_admin_command_does_not_print_password_and_leaves_other_accounts_unchanged(): void
    {
        $existing = User::factory()->create([
            'role' => 'admin',
            'email' => 'tetap@example.test',
            'username' => 'tetapuser',
        ]);
        $existingAttributes = $existing->fresh()->getAttributes();
        $studentsBefore = Student::count();

        $this->artisan('app:create-super-admin')
            ->expectsQuestion('Nama Super Admin', 'Super Admin QA')
            ->expectsQuestion('Email', 'super.qa@example.test')
            ->expectsQuestion('Username', 'superqa')
            ->expectsQuestion('Password', 'rahasia-qa-123')
            ->expectsQuestion('Konfirmasi password', 'rahasia-qa-123')
            ->assertExitCode(0);

        $this->assertStringNotContainsString('rahasia-qa-123', Artisan::output());
        $this->assertSame($existingAttributes, $existing->fresh()->getAttributes());
        $this->assertSame($studentsBefore, Student::count());

        $superAdmin = User::query()->where('email', 'super.qa@example.test')->firstOrFail();

        $this->assertSame('super_admin', $superAdmin->role);
        $this->assertNull($superAdmin->rayon_id);
        $this->assertNull($superAdmin->siswa_id);
        $this->assertTrue(Hash::check('rahasia-qa-123', $superAdmin->password));
    }

    public function test_operational_policies_reject_unknown_role_directly(): void
    {
        $w = $this->makeWorld();
        $unknown = User::factory()->create(['role' => 'manager', 'rayon_id' => $w['rayonA']->id]);

        $this->assertFalse($unknown->can('viewAny', Schedule::class));
        $this->assertFalse($unknown->can('viewAny', Event::class));
        $this->assertFalse($unknown->can('viewAny', DutySchedule::class));
        $this->assertFalse($unknown->can('view', $w['a']['schedule']));
        $this->assertFalse($unknown->can('view', $w['a']['event']));
        $this->assertFalse($unknown->can('view', $w['a']['duty']));

        $this->assertTrue($w['a']['user']->can('viewAny', Schedule::class));
    }

    public function test_super_admin_policy_follows_active_rayon_context(): void
    {
        $w = $this->makeWorld();
        $a = $w['a'];
        $b = $w['b'];

        app(CurrentRayon::class)->set($w['rayonB']);

        foreach (['student', 'schedule', 'event', 'duty', 'attendance', 'execution'] as $key) {
            $this->assertTrue($w['superAdmin']->can('view', $b[$key]), "super view {$key} B saat B aktif");
            $this->assertFalse($w['superAdmin']->can('view', $a[$key]), "super view {$key} A saat B aktif");
        }

        app(CurrentRayon::class)->set($w['rayonA']);

        $this->assertTrue($w['superAdmin']->can('view', $a['student']));
        $this->assertFalse($w['superAdmin']->can('view', $b['student']));

        app(CurrentRayon::class)->set(null);

        $this->assertFalse($w['superAdmin']->can('view', $a['student']));
        $this->assertFalse($w['superAdmin']->can('view', $b['student']));
    }
}
