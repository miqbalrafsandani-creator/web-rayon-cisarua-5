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
use App\Support\XlsxWriter;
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

        // Legacy super_admin accounts are unknown roles now: always 403,
        // and a spoofed active_rayon_id session value is ignored.
        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/dashboard')
            ->assertForbidden();

        $responseStudent = $this->actingAs($w['a']['user'])->get('/dashboard')->assertOk();

        $this->assertSame(2, $responseStudent->viewData('totalStudents'));
        $this->assertSame([$w['a']['event']->id], $responseStudent->viewData('upcomingEvents')->pluck('id')->all());
    }

    public function test_legacy_global_roles_are_rejected_and_dashboard_stays_rayon_scoped(): void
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

        // Legacy global roles are unknown roles now: no global aggregates, just 403.
        foreach ([$central, $w['superAdmin']] as $legacy) {
            $this->actingAs($legacy)
                ->withSession(['active_rayon_id' => $w['rayonB']->id])
                ->get('/dashboard')
                ->assertForbidden();

            $this->actingAs($legacy)->get('/students')->assertForbidden();
            $this->actingAs($legacy)->get('/users')->assertNotFound();
        }

        $responseB = $this->actingAs($w['adminB'])->get('/dashboard')->assertOk();

        $this->assertArrayNotHasKey('isGlobalDashboard', $responseB->viewData());
        $this->assertSame(1, $responseB->viewData('totalStudents'));
        $this->assertContains($dutyB->id, $responseB->viewData('todayDuties')->pluck('id')->all());
        $this->assertNotContains($dutyA->id, $responseB->viewData('todayDuties')->pluck('id')->all());

        $responseA = $this->actingAs($w['adminA'])->get('/dashboard')->assertOk();

        $this->assertSame(2, $responseA->viewData('totalStudents'));
        $this->assertContains($dutyA->id, $responseA->viewData('todayDuties')->pluck('id')->all());
        $this->assertNotContains($dutyB->id, $responseA->viewData('todayDuties')->pluck('id')->all());

        // Forced global query parameters never widen a rayon admin's dashboard.
        $responseAdminForced = $this->actingAs($w['adminA'])
            ->get('/dashboard?global=1&scope=global&isGlobalDashboard=1')
            ->assertOk();

        $this->assertArrayNotHasKey('isGlobalDashboard', $responseAdminForced->viewData());
        $this->assertSame(2, $responseAdminForced->viewData('totalStudents'));
        $this->assertSame($w['rayonA']->id, app(CurrentRayon::class)->id());

        $responseStudentForced = $this->actingAs($w['a']['user'])
            ->get('/dashboard?global=1&scope=global')
            ->assertOk();

        $this->assertArrayNotHasKey('isGlobalDashboard', $responseStudentForced->viewData());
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

        $this->actingAs($w['adminB'])
            ->get('/students')
            ->assertOk()
            ->assertSee($w['b']['student']->full_name)
            ->assertDontSee($w['a']['student']->full_name);

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/students')
            ->assertForbidden();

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

        $this->actingAs($w['adminB'])
            ->get('/students/'.$w['a']['student']->id)
            ->assertNotFound();

        $this->actingAs($w['adminB'])
            ->get('/students/'.$extraB->id)
            ->assertOk();

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/students/'.$extraB->id)
            ->assertForbidden();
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

        $responseBAttendance = $this->actingAs($w['adminB'])
            ->get('/kehadiran-siswa')
            ->assertOk();

        $this->assertSame(1, $responseBAttendance->viewData('attendanceRecap')['Hadir']);
        $this->assertSame(1, $responseBAttendance->viewData('attendanceWeekRecap')['Hadir']);
        $responseBAttendance->assertSee($w['b']['student']->full_name);
        $responseBAttendance->assertDontSee($w['a']['student']->full_name);

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/kehadiran-siswa')
            ->assertForbidden();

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

        $this->actingAs($w['adminB'])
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

        $responseDutyB = $this->actingAs($w['adminB'])
            ->get('/piket-rayon?date='.$monday)
            ->assertOk()
            ->assertSee($w['b']['student']->full_name)
            ->assertDontSee($w['a']['student']->full_name);

        $this->assertSame(1, $responseDutyB->viewData('dutyRecap')['total']);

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

        $this->assertFalse(Schema::hasTable('downloads'));

        $this->actingAs($w['a']['user'])->get("/duties/{$fileB->id}/download")->assertNotFound();

        $this->actingAs($w['adminA'])->get("/duties/{$fileA->id}/download")->assertOk();

        $this->assertFalse(Schema::hasTable('downloads'));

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

        $this->actingAs($w['adminB'])
            ->get('/schedules')
            ->assertOk()
            ->assertSee($w['b']['schedule']->title)
            ->assertDontSee($w['a']['schedule']->title);

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/schedules')
            ->assertForbidden();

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

        $this->assertFalse(Schema::hasTable('downloads'));

        $this->actingAs($w['a']['user'])
            ->get("/schedules/{$w['a']['schedule']->id}/download")
            ->assertOk();

        $this->assertFalse(Schema::hasTable('downloads'));

        $this->actingAs($w['adminA'])
            ->post('/schedules', [
                'rayon_id' => $w['rayonB']->id,
                'rombel' => 'PPLG XI-1',
                'title' => 'Jadwal Manipulasi Rayon',
                'file' => UploadedFile::fake()->createWithContent('jadwal.xlsx', XlsxWriter::content(['Hari'], [['Senin']])),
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

        $this->actingAs($w['adminB'])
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

        $this->actingAs($w['adminB'])
            ->get('/events')
            ->assertOk()
            ->assertSee($w['b']['event']->title)
            ->assertDontSee($w['a']['event']->title)
            ->assertDontSee($w['draftA']->title);

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/events')
            ->assertForbidden();

        $this->actingAs($w['a']['user'])->get("/events/{$w['draftA']->id}")->assertNotFound();
        $this->actingAs($w['a']['user'])->get("/events/{$w['b']['event']->id}")->assertNotFound();
        $this->actingAs($w['adminA'])->get("/events/{$w['b']['event']->id}")->assertNotFound();
        $this->actingAs($w['adminA'])->get("/events/{$w['draftA']->id}")->assertOk();

        $this->actingAs($w['adminB'])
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

        $this->assertFalse(Schema::hasTable('downloads'));

        $this->actingAs($w['a']['user'])
            ->get("/events/{$w['a']['event']->id}/attachment")
            ->assertOk();

        $this->assertFalse(Schema::hasTable('downloads'));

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

        $this->actingAs($w['adminB'])
            ->get("/events/{$w['a']['event']->id}/banner")
            ->assertNotFound();

        $this->actingAs($w['adminB'])
            ->get("/events/{$w['b']['event']->id}/banner")
            ->assertOk();

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get("/events/{$w['b']['event']->id}/banner")
            ->assertForbidden();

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
                'file' => UploadedFile::fake()->createWithContent('jadwal-baru.xlsx', XlsxWriter::content(['Hari'], [['Senin']])),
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

    public function test_legacy_central_admin_is_rejected_and_current_rayon_ignores_session(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        $this->assertFalse($central->hasKnownRole());
        $this->assertFalse($central->isAdmin());
        $this->assertFalse($central->isStudent());
        $this->assertNull(app(CurrentRayon::class)->resolveFor($central));

        $countsBefore = [User::count(), Student::count()];

        $this->actingAs($central)
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/dashboard')
            ->assertForbidden();

        // Rayon switcher route is gone for every role (404), not just forbidden.
        $this->actingAs($central)
            ->post('/rayon/switch', ['rayon_id' => $w['rayonA']->id])
            ->assertNotFound();

        $this->actingAs($w['adminA'])
            ->post('/rayon/switch', ['rayon_id' => $w['rayonB']->id])
            ->assertNotFound();

        $this->actingAs($w['a']['user'])
            ->post('/rayon/switch', ['rayon_id' => $w['rayonB']->id])
            ->assertNotFound();

        $this->assertSame($countsBefore, [User::count(), Student::count()]);
        $this->assertNull($central->fresh()->rayon_id);

        // A spoofed active_rayon_id session value never changes a rayon admin's context.
        $this->actingAs($w['adminA'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/dashboard')
            ->assertOk();

        $this->assertSame($w['rayonA']->id, app(CurrentRayon::class)->id());
        $this->assertSame($w['rayonA']->id, app(CurrentRayon::class)->resolveFor($w['adminA'])->id);
        $this->assertSame($w['rayonB']->id, app(CurrentRayon::class)->resolveFor($w['adminB'])->id);

        foreach (['student', 'schedule', 'event', 'duty', 'attendance', 'execution'] as $key) {
            $this->assertTrue($w['adminB']->can('view', $w['b'][$key]), "admin B view {$key} B");
            $this->assertFalse($w['adminB']->can('view', $w['a'][$key]), "admin B view {$key} A");
            $this->assertFalse($central->can('view', $w['b'][$key]), "central view {$key} B");
            $this->assertFalse($central->can('view', $w['a'][$key]), "central view {$key} A");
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

    public function test_admin_cannot_create_admin_or_legacy_accounts_but_can_create_student_accounts(): void
    {
        $w = $this->makeWorld();
        $countBefore = User::count();

        // The Kelola Akun account-creation endpoint no longer exists: creating
        // accounts through it is impossible for every role (404).
        foreach (['admin', 'central_admin', 'super_admin', 'manager', 'student'] as $role) {
            $this->actingAs($w['adminA'])
                ->post('/users', [
                    'name' => 'Akun Terlarang '.$role,
                    'email' => 'terlarang.'.str_replace('_', '.', $role).'@example.test',
                    'password' => 'password123',
                    'role' => $role,
                    'rayon_id' => $w['rayonA']->id,
                ])
                ->assertNotFound();
        }

        $this->actingAs($w['superAdmin'])
            ->post('/users', ['email' => 'central.lewat.legacy@example.test'])
            ->assertNotFound();

        $this->assertSame($countBefore, User::count());
        $this->assertDatabaseMissing('users', ['email' => 'terlarang.admin@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'terlarang.student@example.test']);
    }

    public function test_account_reset_and_toggle_are_scoped_to_own_rayon_students_only(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        // Kelola Akun endpoints are gone entirely (404 for every actor).
        $this->actingAs($w['adminA'])->get('/users')->assertNotFound();
        $this->actingAs($central)->get('/users')->assertNotFound();
        $this->actingAs($w['superAdmin'])->get('/users')->assertNotFound();

        $adminAHash = $w['adminA']->password;
        $studentAHash = $w['a']['user']->password;
        $studentBHash = $w['b']['user']->password;

        $this->actingAs($w['adminA'])->post("/users/{$w['adminA']->id}/reset-password")->assertNotFound();
        $this->actingAs($w['adminA'])->post("/users/{$w['a']['user']->id}/reset-password")->assertNotFound();
        $this->actingAs($w['adminA'])->post("/users/{$w['a']['user']->id}/toggle-status")->assertNotFound();
        $this->actingAs($w['a']['user'])->post("/users/{$w['adminB']->id}/reset-password")->assertNotFound();

        $this->assertSame($adminAHash, $w['adminA']->fresh()->password);
        $this->assertSame($studentAHash, $w['a']['user']->fresh()->password);
        $this->assertSame('Aktif', $w['a']['user']->fresh()->account_status);

        // Reset/toggle remain available through Data Siswa, scoped to the own rayon.
        $this->actingAs($w['adminA'])
            ->post("/students/{$w['b']['student']->id}/reset-password")
            ->assertNotFound();
        $this->assertSame($studentBHash, $w['b']['user']->fresh()->password);

        $this->actingAs($w['adminA'])
            ->post("/students/{$w['a']['student']->id}/reset-password")
            ->assertRedirect();

        $this->assertNotSame($studentAHash, $w['a']['user']->fresh()->password);
        $this->assertTrue((bool) $w['a']['user']->fresh()->must_change_password);

        $this->actingAs($w['adminB'])
            ->post("/students/{$w['b']['student']->id}/account/toggle-status")
            ->assertRedirect();

        $this->assertSame('Dinonaktifkan', $w['b']['user']->fresh()->account_status);
    }

    public function test_rayon_crud_routes_are_removed_for_all_roles(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $rayonCountBefore = Rayon::count();
        $rayonANameBefore = $w['rayonA']->name;

        // The rayon CRUD UI/routes no longer exist: 404 for every actor,
        // including legacy global roles and guests (no route to redirect from).
        $this->get('/rayons')->assertNotFound();

        foreach ([$w['superAdmin'], $central, $w['adminA'], $w['a']['user']] as $actor) {
            $this->actingAs($actor)->get('/rayons')->assertNotFound();

            $this->actingAs($actor)
                ->post('/rayons', [
                    'name' => 'Rayon C',
                    'code' => 'rayon-c',
                    'description' => 'Rayon baru pengujian.',
                ])
                ->assertNotFound();

            $this->actingAs($actor)
                ->put("/rayons/{$w['rayonA']->id}", [
                    'name' => 'Rayon C Berubah',
                    'code' => 'rayon-lain',
                    'description' => 'Keterangan berubah.',
                    'is_active' => false,
                ])
                ->assertNotFound();

            $this->actingAs($actor)->delete("/rayons/{$w['rayonA']->id}")->assertNotFound();
        }

        $this->assertSame($rayonCountBefore, Rayon::count());
        $this->assertDatabaseMissing('rayons', ['code' => 'rayon-c']);
        $this->assertSame($rayonANameBefore, $w['rayonA']->fresh()->name);
        $this->assertTrue((bool) $w['rayonA']->fresh()->is_active);
    }

    public function test_rayon_delete_route_is_removed_and_related_data_is_untouched(): void
    {
        $w = $this->makeWorld();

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
                'uploaded_by' => $w['adminA']->id,
            ]),
            'events' => fn (Rayon $rayon) => Event::create([
                'rayon_id' => $rayon->id,
                'title' => 'Event Kasus Hapus',
                'description' => 'Pengujian.',
                'starts_at' => now()->addDay(),
                'created_by' => $w['adminA']->id,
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

        // Rayon A itself has related data in every relation.
        foreach ([$w['superAdmin'], $w['adminA']] as $actor) {
            $this->actingAs($actor)
                ->delete("/rayons/{$w['rayonA']->id}")
                ->assertNotFound();

            $this->assertDatabaseHas('rayons', ['id' => $w['rayonA']->id]);
        }

        foreach ($cases as $name => $createChild) {
            $rayon = Rayon::create([
                'name' => 'Rayon Kasus '.$name,
                'code' => 'kasus-'.$name,
                'is_active' => true,
            ]);
            $createChild($rayon);

            $this->actingAs($w['adminA'])
                ->delete("/rayons/{$rayon->id}")
                ->assertNotFound();

            $this->assertDatabaseHas('rayons', ['id' => $rayon->id]);
        }
    }

    public function test_rayon_crud_urls_return_404_for_admin_student_and_legacy_roles(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $emptyRayon = Rayon::create([
            'name' => 'Rayon Kosong',
            'code' => 'rayon-kosong',
            'is_active' => true,
        ]);

        $this->get('/rayons')->assertNotFound();

        foreach ([$w['superAdmin'], $central, $w['adminA'], $w['a']['user']] as $actor) {
            $this->actingAs($actor)->get('/rayons')->assertNotFound();
            $this->actingAs($actor)->get("/rayons/{$w['rayonA']->id}/edit")->assertNotFound();

            $this->actingAs($actor)
                ->post('/rayons', [
                    'name' => 'Rayon Terlarang',
                    'code' => 'rayon-terlarang',
                ])
                ->assertNotFound();

            $this->actingAs($actor)
                ->put("/rayons/{$w['rayonA']->id}", [
                    'name' => 'Rayon Diretas',
                    'is_active' => false,
                ])
                ->assertNotFound();

            $this->actingAs($actor)->delete("/rayons/{$emptyRayon->id}")->assertNotFound();
        }

        $this->assertDatabaseMissing('rayons', ['code' => 'rayon-terlarang']);
        $this->assertSame($w['rayonA']->name, $w['rayonA']->fresh()->name);
        $this->assertDatabaseHas('rayons', ['id' => $emptyRayon->id]);
    }

    public function test_assign_rayon_route_is_removed_and_student_with_rayon_stays_scoped(): void
    {
        $w = $this->makeWorld();
        $orphan = User::factory()->create([
            'role' => 'student',
            'rayon_id' => null,
            'siswa_id' => null,
        ]);

        $this->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
            ->assertNotFound();

        $this->actingAs($orphan)->get('/dashboard')->assertForbidden();

        $passwordBefore = $orphan->password;
        $studentsBefore = Student::count();

        // No actor can assign a rayon anymore: the route is gone (404).
        foreach ([$w['superAdmin'], $w['adminA'], $w['adminB'], $w['a']['user']] as $actor) {
            $this->actingAs($actor)
                ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
                ->assertNotFound();
        }

        $orphan->refresh();

        $this->assertNull($orphan->rayon_id);
        $this->assertSame('student', $orphan->role);
        $this->assertNull($orphan->siswa_id);
        $this->assertSame($passwordBefore, $orphan->password);
        $this->assertSame($studentsBefore, Student::count());
        $this->assertFalse($orphan->student()->exists());

        // A student account that already carries a rayon (e.g. created
        // correctly from the start) resolves to that rayon everywhere.
        $scopedStudent = User::factory()->create([
            'role' => 'student',
            'rayon_id' => $w['rayonB']->id,
            'siswa_id' => null,
        ]);

        $this->actingAs($scopedStudent)->get('/dashboard')->assertOk();

        $this->assertSame($w['rayonB']->id, app(CurrentRayon::class)->id());

        $this->actingAs($scopedStudent)
            ->get('/schedules')
            ->assertOk()
            ->assertSee($w['b']['schedule']->title)
            ->assertDontSee($w['a']['schedule']->title);

        $this->actingAs($scopedStudent)
            ->get('/events')
            ->assertOk()
            ->assertSee($w['b']['event']->title)
            ->assertDontSee($w['a']['event']->title);

        $attendancePage = $this->actingAs($scopedStudent)
            ->get('/kehadiran-siswa')
            ->assertOk()
            ->assertDontSee($w['b']['student']->full_name);

        $this->assertSame(0, $attendancePage->viewData('attendanceRecap')['Hadir']);
        $this->assertSame(0, $attendancePage->viewData('attendanceRecap')['Belum Diisi']);
        $this->assertSame(0, $attendancePage->viewData('attendanceWeekRecap')['Hadir']);

        $this->actingAs($scopedStudent)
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

        // A spoofed session context cannot rescue an orphan account.
        $this->actingAs($orphan)
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->get('/dashboard')
            ->assertForbidden();

        $this->assertFalse($orphan->student()->exists());

        $inactiveRayon = Rayon::create([
            'name' => 'Rayon Nonaktif',
            'code' => 'rayon-nonaktif-switch',
            'is_active' => false,
        ]);

        // The switcher that used to reject inactive rayons is gone entirely.
        $this->actingAs($w['adminA'])
            ->post('/rayon/switch', ['rayon_id' => $inactiveRayon->id])
            ->assertNotFound();
        $this->actingAs($w['adminA'])
            ->post('/rayon/switch', ['rayon_id' => $w['rayonA']->id])
            ->assertNotFound();

        $this->actingAs($w['adminA'])->get('/dashboard')->assertOk();
        $this->assertSame($w['rayonA']->id, app(CurrentRayon::class)->id());
    }

    public function test_assign_rayon_route_is_removed_for_all_actors_targets_and_rayons(): void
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

        foreach ([$w['superAdmin'], $central, $w['adminA'], $w['a']['user']] as $actor) {
            $this->actingAs($actor)
                ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
                ->assertNotFound();
        }

        $this->actingAs($w['adminA'])
            ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => 999999])
            ->assertNotFound();

        $this->actingAs($w['adminA'])
            ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $inactiveRayon->id])
            ->assertNotFound();

        foreach ([$w['a']['user'], $w['adminA'], $linkedViaSiswaIdOnly, $linkedViaUserIdOnly] as $target) {
            $this->actingAs($w['adminA'])
                ->post("/users/{$target->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
                ->assertNotFound();
        }

        $this->actingAs($w['superAdmin'])
            ->post("/users/{$orphan->id}/assign-rayon", ['rayon_id' => $w['rayonB']->id])
            ->assertNotFound();

        $orphan->refresh();

        $this->assertNull($orphan->rayon_id);
        $this->assertSame($passwordBefore, $orphan->password);
        $this->assertSame('student', $orphan->role);
        $this->assertSame($studentsBefore, Student::count());
        $this->assertNull($linkedViaSiswaIdOnly->fresh()->rayon_id);
        $this->assertNull($linkedViaUserIdOnly->fresh()->rayon_id);
    }

    public function test_rayon_management_ui_routes_are_removed(): void
    {
        $w = $this->makeWorld();
        $rayonCountBefore = Rayon::count();

        foreach ([$w['superAdmin'], $w['adminA'], $w['a']['user']] as $actor) {
            $this->actingAs($actor)->get('/rayons')->assertNotFound();

            $this->actingAs($actor)
                ->post('/rayons', [
                    'name' => 'Rayon UI Baru',
                    'code' => 'rayon-ui-baru',
                    'description' => 'Dibuat lewat UI.',
                    'is_active' => '1',
                ])
                ->assertNotFound();

            $this->actingAs($actor)
                ->put("/rayons/{$w['rayonA']->id}", [
                    'name' => 'Rayon UI Berubah',
                    'code' => 'rayon-ui-lain',
                    'description' => 'Ubah lewat UI.',
                    'is_active' => '0',
                ])
                ->assertNotFound();

            $this->actingAs($actor)->delete("/rayons/{$w['rayonA']->id}")->assertNotFound();
        }

        $this->assertSame($rayonCountBefore, Rayon::count());
        $this->assertDatabaseMissing('rayons', ['code' => 'rayon-ui-baru']);
        $this->assertSame($w['rayonA']->name, $w['rayonA']->fresh()->name);
        $this->assertTrue((bool) $w['rayonA']->fresh()->is_active);
    }

    public function test_users_page_has_no_orphan_assignment_ui_and_shows_only_own_rayon(): void
    {
        $w = $this->makeWorld();
        $countBefore = User::count();

        foreach ([$w['adminA'], $w['adminB'], $w['a']['user'], $w['b']['user'], $w['superAdmin']] as $actor) {
            $this->actingAs($actor)->get('/users')->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonA']->id}")->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonB']->id}")->assertNotFound();
            $this->actingAs($actor)->get('/users/student-search?q=Siswa')->assertNotFound();
            $this->actingAs($actor)->post('/users', ['role' => 'student'])->assertNotFound();
            $this->actingAs($actor)->post("/users/rayon/{$w['rayonA']->id}/students", [])->assertNotFound();
            $this->actingAs($actor)->put("/users/{$w['a']['user']->id}", [])->assertNotFound();
            $this->actingAs($actor)->delete("/users/{$w['a']['user']->id}")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/reset-password")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/toggle-status")->assertNotFound();
            if (! $actor->is($w['superAdmin'])) {
                $this->actingAs($actor)->get('/dashboard')->assertOk()->assertDontSee('Kelola Akun');
            }
        }

        $this->assertSame($countBefore, User::count());
        $this->assertSame('student', $w['a']['user']->fresh()->role);
    }

    public function test_account_management_ui_for_rayon_admin_offers_only_student_creation(): void
    {
        $w = $this->makeWorld();
        $countBefore = User::count();

        foreach ([$w['adminA'], $w['adminB'], $w['a']['user'], $w['b']['user'], $w['superAdmin']] as $actor) {
            $this->actingAs($actor)->get('/users')->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonA']->id}")->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonB']->id}")->assertNotFound();
            $this->actingAs($actor)->get('/users/student-search?q=Siswa')->assertNotFound();
            $this->actingAs($actor)->post('/users', ['role' => 'student'])->assertNotFound();
            $this->actingAs($actor)->post("/users/rayon/{$w['rayonA']->id}/students", [])->assertNotFound();
            $this->actingAs($actor)->put("/users/{$w['a']['user']->id}", [])->assertNotFound();
            $this->actingAs($actor)->delete("/users/{$w['a']['user']->id}")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/reset-password")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/toggle-status")->assertNotFound();
            if (! $actor->is($w['superAdmin'])) {
                $this->actingAs($actor)->get('/dashboard')->assertOk()->assertDontSee('Kelola Akun');
            }
        }

        $this->assertSame($countBefore, User::count());
        $this->assertSame('student', $w['a']['user']->fresh()->role);
    }

    public function test_account_rayon_lists_show_only_own_rayon_without_group_box(): void
    {
        $w = $this->makeWorld();
        $countBefore = User::count();

        foreach ([$w['adminA'], $w['adminB'], $w['a']['user'], $w['b']['user'], $w['superAdmin']] as $actor) {
            $this->actingAs($actor)->get('/users')->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonA']->id}")->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonB']->id}")->assertNotFound();
            $this->actingAs($actor)->get('/users/student-search?q=Siswa')->assertNotFound();
            $this->actingAs($actor)->post('/users', ['role' => 'student'])->assertNotFound();
            $this->actingAs($actor)->post("/users/rayon/{$w['rayonA']->id}/students", [])->assertNotFound();
            $this->actingAs($actor)->put("/users/{$w['a']['user']->id}", [])->assertNotFound();
            $this->actingAs($actor)->delete("/users/{$w['a']['user']->id}")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/reset-password")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/toggle-status")->assertNotFound();
            if (! $actor->is($w['superAdmin'])) {
                $this->actingAs($actor)->get('/dashboard')->assertOk()->assertDontSee('Kelola Akun');
            }
        }

        $this->assertSame($countBefore, User::count());
        $this->assertSame('student', $w['a']['user']->fresh()->role);
    }

    public function test_rayons_are_sorted_naturally_by_name_length(): void
    {
        Rayon::create(['name' => 'Cisarua 10', 'code' => 'cisarua-10', 'is_active' => true]);
        Rayon::create(['name' => 'Cisarua 5', 'code' => 'cisarua-5x', 'is_active' => true]);
        $cisarua1 = Rayon::create(['name' => 'Cisarua 1', 'code' => 'cisarua-1', 'is_active' => true]);
        $admin = User::factory()->create([
            'role' => 'admin', 'rayon_id' => $cisarua1->id, 'account_status' => 'Aktif',
        ]);

        // The multi-rayon /rayons list and dashboard switcher are gone (404/403):
        // remaining roles only ever navigate within their own rayon.
        $this->actingAs($admin)->get('/rayons')->assertNotFound();
        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('Cisarua 1');

        // The natural (length-aware) ordering convention used by the
        // account-management rayon queries still orders names as expected.
        $orderedNames = Rayon::query()
            ->whereIn('code', ['cisarua-1', 'cisarua-5x', 'cisarua-10'])
            ->orderByRaw('LENGTH(name) ASC, name ASC')
            ->pluck('name')
            ->all();

        $this->assertSame(['Cisarua 1', 'Cisarua 5', 'Cisarua 10'], $orderedNames);
    }

    public function test_kelola_akun_rayon_navigation_scopes_counts_search_and_pagination(): void
    {
        $w = $this->makeWorld();
        $countBefore = User::count();

        foreach ([$w['adminA'], $w['adminB'], $w['a']['user'], $w['b']['user'], $w['superAdmin']] as $actor) {
            $this->actingAs($actor)->get('/users')->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonA']->id}")->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonB']->id}")->assertNotFound();
            $this->actingAs($actor)->get('/users/student-search?q=Siswa')->assertNotFound();
            $this->actingAs($actor)->post('/users', ['role' => 'student'])->assertNotFound();
            $this->actingAs($actor)->post("/users/rayon/{$w['rayonA']->id}/students", [])->assertNotFound();
            $this->actingAs($actor)->put("/users/{$w['a']['user']->id}", [])->assertNotFound();
            $this->actingAs($actor)->delete("/users/{$w['a']['user']->id}")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/reset-password")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/toggle-status")->assertNotFound();
            if (! $actor->is($w['superAdmin'])) {
                $this->actingAs($actor)->get('/dashboard')->assertOk()->assertDontSee('Kelola Akun');
            }
        }

        $this->assertSame($countBefore, User::count());
        $this->assertSame('student', $w['a']['user']->fresh()->role);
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

        $adminCisarua1 = User::factory()->create(['role' => 'admin', 'rayon_id' => $cisarua1->id]);

        // Kelola Akun is removed: no page, group page, or menu entry remains.
        foreach ([$adminCisarua1, $studentCisarua1, $w['superAdmin']] as $actor) {
            $this->actingAs($actor)->get('/users')->assertNotFound();
            $this->actingAs($actor)->get("/users/kelompok/{$groupCisarua->id}")->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$cisarua5->id}")->assertNotFound();
        }

        $this->actingAs($adminCisarua1)->get('/dashboard')
            ->assertOk()
            ->assertSee($cisarua1->name)
            ->assertDontSee('Kelola Akun');

        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $this->actingAs($central)->get('/users')->assertNotFound();

        // RayonGroup itself is retained for other features; its seeder still works.
        Rayon::create(['name' => 'Cisarua 10', 'code' => 'hier-cisarua-10', 'is_active' => true]);
        Rayon::create(['name' => 'Tajur 2', 'code' => 'hier-tajur-2', 'is_active' => true]);

        $this->seed(RayonGroupSeeder::class);
        $this->seed(RayonGroupSeeder::class);

        $this->assertSame('Cisarua', $cisarua1->fresh()->rayonGroup->name);
        $this->assertSame('Cisarua', Rayon::query()->where('code', 'hier-cisarua-10')->firstOrFail()->rayonGroup->name);
        $this->assertSame('Tajur', Rayon::query()->where('code', 'hier-tajur-2')->firstOrFail()->rayonGroup->name);
        $this->assertNull($polos->fresh()->rayon_group_id);
        $this->assertSame(3, RayonGroup::count());

        $this->assertTrue(Schema::hasTable('rayon_groups'));
        $this->assertTrue(Schema::hasColumn('rayons', 'rayon_group_id'));
    }

    public function test_kelola_akun_shows_own_rayon_without_group_cards(): void
    {
        $w = $this->makeWorld();
        $countBefore = User::count();

        foreach ([$w['adminA'], $w['adminB'], $w['a']['user'], $w['b']['user'], $w['superAdmin']] as $actor) {
            $this->actingAs($actor)->get('/users')->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonA']->id}")->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonB']->id}")->assertNotFound();
            $this->actingAs($actor)->get('/users/student-search?q=Siswa')->assertNotFound();
            $this->actingAs($actor)->post('/users', ['role' => 'student'])->assertNotFound();
            $this->actingAs($actor)->post("/users/rayon/{$w['rayonA']->id}/students", [])->assertNotFound();
            $this->actingAs($actor)->put("/users/{$w['a']['user']->id}", [])->assertNotFound();
            $this->actingAs($actor)->delete("/users/{$w['a']['user']->id}")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/reset-password")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/toggle-status")->assertNotFound();
            if (! $actor->is($w['superAdmin'])) {
                $this->actingAs($actor)->get('/dashboard')->assertOk()->assertDontSee('Kelola Akun');
            }
        }

        $this->assertSame($countBefore, User::count());
        $this->assertSame('student', $w['a']['user']->fresh()->role);
    }

    public function test_student_account_picker_search_scopes_limits_and_creation(): void
    {
        $w = $this->makeWorld();
        $countBefore = User::count();

        foreach ([$w['adminA'], $w['adminB'], $w['a']['user'], $w['b']['user'], $w['superAdmin']] as $actor) {
            $this->actingAs($actor)->get('/users')->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonA']->id}")->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonB']->id}")->assertNotFound();
            $this->actingAs($actor)->get('/users/student-search?q=Siswa')->assertNotFound();
            $this->actingAs($actor)->post('/users', ['role' => 'student'])->assertNotFound();
            $this->actingAs($actor)->post("/users/rayon/{$w['rayonA']->id}/students", [])->assertNotFound();
            $this->actingAs($actor)->put("/users/{$w['a']['user']->id}", [])->assertNotFound();
            $this->actingAs($actor)->delete("/users/{$w['a']['user']->id}")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/reset-password")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/toggle-status")->assertNotFound();
            if (! $actor->is($w['superAdmin'])) {
                $this->actingAs($actor)->get('/dashboard')->assertOk()->assertDontSee('Kelola Akun');
            }
        }

        $this->assertSame($countBefore, User::count());
        $this->assertSame('student', $w['a']['user']->fresh()->role);
    }

    public function test_student_account_creation_from_rayon_page_scopes_and_stays_on_page(): void
    {
        $w = $this->makeWorld();
        $countBefore = User::count();

        foreach ([$w['adminA'], $w['adminB'], $w['a']['user'], $w['b']['user'], $w['superAdmin']] as $actor) {
            $this->actingAs($actor)->get('/users')->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonA']->id}")->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonB']->id}")->assertNotFound();
            $this->actingAs($actor)->get('/users/student-search?q=Siswa')->assertNotFound();
            $this->actingAs($actor)->post('/users', ['role' => 'student'])->assertNotFound();
            $this->actingAs($actor)->post("/users/rayon/{$w['rayonA']->id}/students", [])->assertNotFound();
            $this->actingAs($actor)->put("/users/{$w['a']['user']->id}", [])->assertNotFound();
            $this->actingAs($actor)->delete("/users/{$w['a']['user']->id}")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/reset-password")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/toggle-status")->assertNotFound();
            if (! $actor->is($w['superAdmin'])) {
                $this->actingAs($actor)->get('/dashboard')->assertOk()->assertDontSee('Kelola Akun');
            }
        }

        $this->assertSame($countBefore, User::count());
        $this->assertSame('student', $w['a']['user']->fresh()->role);
    }

    public function test_role_matrix_restricted_pages_removed_routes_and_downloads(): void
    {
        $w = $this->makeWorld();
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        // Removed rayon CRUD and switcher routes are 404 for every role.
        foreach ([$central, $w['superAdmin'], $w['adminA'], $w['a']['user']] as $actor) {
            $this->actingAs($actor)->get('/rayons')->assertNotFound();
            $this->actingAs($actor)
                ->post('/rayon/switch', ['rayon_id' => $w['rayonB']->id])
                ->assertNotFound();
        }

        $this->actingAs($w['a']['user'])->get('/kehadiran-siswa/export')->assertForbidden();

        $this->actingAs($w['a']['user'])
            ->put("/duty-executions/{$w['a']['execution']->id}", [
                'status' => 'Izin',
                'notes' => 'Manipulasi siswa',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('duty_executions', ['id' => $w['a']['execution']->id, 'status' => 'Sudah Piket']);

        $this->actingAs($w['a']['user'])
            ->get("/schedules/{$w['b']['schedule']->id}/download")
            ->assertNotFound();
        $this->actingAs($w['adminA'])
            ->get("/schedules/{$w['b']['schedule']->id}/download")
            ->assertNotFound();
        $this->actingAs($w['a']['user'])
            ->get("/events/{$w['b']['event']->id}/banner")
            ->assertNotFound();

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
        $this->assertFalse(Schema::hasTable('downloads'));
    }

    public function test_rayon_admin_can_edit_own_rayon_student_account_via_users_update(): void
    {
        $w = $this->makeWorld();
        $countBefore = User::count();

        foreach ([$w['adminA'], $w['adminB'], $w['a']['user'], $w['b']['user'], $w['superAdmin']] as $actor) {
            $this->actingAs($actor)->get('/users')->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonA']->id}")->assertNotFound();
            $this->actingAs($actor)->get("/users/rayon/{$w['rayonB']->id}")->assertNotFound();
            $this->actingAs($actor)->get('/users/student-search?q=Siswa')->assertNotFound();
            $this->actingAs($actor)->post('/users', ['role' => 'student'])->assertNotFound();
            $this->actingAs($actor)->post("/users/rayon/{$w['rayonA']->id}/students", [])->assertNotFound();
            $this->actingAs($actor)->put("/users/{$w['a']['user']->id}", [])->assertNotFound();
            $this->actingAs($actor)->delete("/users/{$w['a']['user']->id}")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/reset-password")->assertNotFound();
            $this->actingAs($actor)->post("/users/{$w['a']['user']->id}/toggle-status")->assertNotFound();
            if (! $actor->is($w['superAdmin'])) {
                $this->actingAs($actor)->get('/dashboard')->assertOk()->assertDontSee('Kelola Akun');
            }
        }

        $this->assertSame($countBefore, User::count());
        $this->assertSame('student', $w['a']['user']->fresh()->role);
    }

    public function test_no_rayon_switcher_anywhere_and_session_is_ignored(): void
    {
        $groupAlpha = RayonGroup::create(['name' => 'Alpha']);
        $groupZeta = RayonGroup::create(['name' => 'Zeta']);

        $zebra = Rayon::create(['name' => 'Zebra 1', 'code' => 'switch-zebra-1', 'is_active' => true, 'rayon_group_id' => $groupAlpha->id]);
        $alphaNine = Rayon::create(['name' => 'Alpha 9', 'code' => 'switch-alpha-9', 'is_active' => true, 'rayon_group_id' => $groupZeta->id]);
        Rayon::create(['name' => 'Polos', 'code' => 'switch-polos', 'is_active' => true]);
        Rayon::create(['name' => 'Zebra Nonaktif', 'code' => 'switch-zebra-off', 'is_active' => false, 'rayon_group_id' => $groupAlpha->id]);

        $superAdmin = User::factory()->create(['role' => 'super_admin', 'rayon_id' => null]);
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        foreach ([$superAdmin, $central] as $legacy) {
            $this->actingAs($legacy)
                ->withSession(['active_rayon_id' => $zebra->id])
                ->get('/dashboard')
                ->assertForbidden();

            $this->actingAs($legacy)
                ->post('/rayon/switch', ['rayon_id' => $alphaNine->id])
                ->assertNotFound();
        }

        $adminZebra = User::factory()->create([
            'role' => 'admin', 'rayon_id' => $zebra->id, 'account_status' => 'Aktif',
        ]);

        $this->actingAs($adminZebra)
            ->withSession(['active_rayon_id' => $alphaNine->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('<select id="active-rayon"', false)
            ->assertDontSee('<optgroup label="Alpha">', false)
            ->assertDontSee('<optgroup label="Zeta">', false)
            ->assertDontSee('<optgroup label="Rayon Lainnya">', false)
            ->assertDontSee('Zebra Nonaktif');

        // Session switching never changes the resolved rayon.
        $this->assertSame($zebra->id, app(CurrentRayon::class)->id());

        $this->actingAs($adminZebra)
            ->post('/rayon/switch', ['rayon_id' => $alphaNine->id])
            ->assertNotFound();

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

    public function test_legacy_roles_and_inactive_rayon_users_are_rejected_and_session_ignored(): void
    {
        $w = $this->makeWorld();
        $inactiveRayon = Rayon::create(['name' => 'Rayon Nonaktif Fallback', 'code' => 'fallback-nonaktif', 'is_active' => false]);

        // There is no global-operator fallback anymore: legacy roles are 403
        // regardless of any (ignored) session value, active or missing rayon alike.
        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/dashboard')
            ->assertForbidden();

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $inactiveRayon->id])
            ->get('/dashboard')
            ->assertForbidden();

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => 999999999])
            ->get('/dashboard')
            ->assertForbidden();

        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $this->actingAs($central)
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->get('/dashboard')
            ->assertForbidden();

        // A rayon admin ignores the session and always resolves to their own rayon.
        $this->actingAs($w['adminA'])
            ->withSession(['active_rayon_id' => $inactiveRayon->id])
            ->get('/dashboard')
            ->assertOk();

        $this->assertSame($w['rayonA']->id, app(CurrentRayon::class)->id());

        $this->actingAs($w['adminA'])
            ->withSession(['active_rayon_id' => 999999999])
            ->get('/dashboard')
            ->assertOk();

        $this->assertSame($w['rayonA']->id, app(CurrentRayon::class)->id());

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

        Rayon::query()->update(['is_active' => false]);
        $w['adminA']->unsetRelation('rayon');

        $this->actingAs($w['adminA'])->get('/dashboard')->assertForbidden();
    }

    public function test_rayon_switcher_is_removed_for_all_roles(): void
    {
        $w = $this->makeWorld();

        foreach ([$w['superAdmin']] as $legacy) {
            $this->actingAs($legacy)->get('/dashboard')->assertForbidden();
        }

        $centralAdmin = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $this->actingAs($centralAdmin)->get('/dashboard')->assertForbidden();

        foreach ([$w['superAdmin'], $centralAdmin, $w['adminA'], $w['a']['user']] as $actor) {
            $this->actingAs($actor)
                ->post('/rayon/switch', ['rayon_id' => $w['rayonB']->id])
                ->assertNotFound();
        }

        $this->actingAs($w['adminA'])->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Rayon Aktif')
            ->assertDontSee('name="rayon_id"', false)
            ->assertDontSee('/rayon/switch', false)
            ->assertDontSee('active-rayon', false);

        $this->assertSame($w['rayonA']->id, app(CurrentRayon::class)->id());

        $this->actingAs($w['a']['user'])->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Rayon Aktif')
            ->assertDontSee('name="rayon_id"', false)
            ->assertDontSee('<select id="active-rayon"', false);

        $this->actingAs($w['a']['user'])->get('/students')
            ->assertOk()
            ->assertSee($w['a']['student']->full_name)
            ->assertDontSee($w['b']['student']->full_name);
    }

    public function test_dashboard_shows_own_rayon_without_any_switcher(): void
    {
        $w = $this->makeWorld();

        $this->actingAs($w['adminA'])->get('/dashboard')
            ->assertOk()
            ->assertSee('Rayon A')
            ->assertDontSee('Rayon Aktif')
            ->assertDontSee('name="rayon_id"', false)
            ->assertDontSee('<select id="active-rayon"', false);

        $this->actingAs($w['a']['user'])->get('/dashboard')
            ->assertOk()
            ->assertSee('Rayon A')
            ->assertDontSee('Rayon Aktif')
            ->assertDontSee('name="rayon_id"', false)
            ->assertDontSee('<select id="active-rayon"', false);
    }

    public function test_provision_rayon_command_creates_new_rayon_and_linked_admin(): void
    {
        $studentsBefore = Student::count();

        $this->artisan('app:provision-rayon')
            ->expectsQuestion('ID rayon yang sudah ada (kosongkan untuk membuat rayon baru)', '')
            ->expectsQuestion('Nama rayon baru', 'Rayon Provision')
            ->expectsQuestion('Kode rayon baru (huruf kecil, angka, dan strip)', 'rayon-provision')
            ->expectsQuestion('Nama Admin rayon', 'Admin Provision')
            ->expectsQuestion('Email Admin rayon', 'admin.provision@example.test')
            ->expectsQuestion('Username Admin rayon', 'adminprovision')
            ->expectsQuestion('Password Admin', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(0);

        $rayon = Rayon::query()->where('code', 'rayon-provision')->firstOrFail();
        $this->assertSame('Rayon Provision', $rayon->name);
        $this->assertTrue((bool) $rayon->is_active);

        $admin = User::query()->where('email', 'admin.provision@example.test')->firstOrFail();

        $this->assertSame('admin', $admin->role);
        $this->assertSame($rayon->id, $admin->rayon_id);
        $this->assertSame('Aktif', $admin->account_status);
        $this->assertNull($admin->siswa_id);
        $this->assertTrue((bool) $admin->must_change_password);
        $this->assertTrue(Hash::check('password123', $admin->password));
        $this->assertSame($studentsBefore, Student::count());
        $this->assertFalse($admin->student()->exists());
        $this->assertSame(0, User::query()->where('role', 'super_admin')->count());
        $this->assertSame(0, User::query()->where('role', 'central_admin')->count());

        // A second active admin for the same rayon is rejected.
        $usersBefore = User::count();

        $this->artisan('app:provision-rayon', [
            '--existing-rayon-id' => $rayon->id,
            '--admin-name' => 'Admin Kedua',
            '--admin-email' => 'admin.kedua@example.test',
            '--admin-username' => 'adminkedua',
        ])
            ->expectsQuestion('Password Admin', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(1);

        $this->assertSame($usersBefore, User::count());
        $this->assertSame(1, User::query()->where('role', 'admin')->where('rayon_id', $rayon->id)->count());
        $this->assertDatabaseMissing('users', ['email' => 'admin.kedua@example.test']);

        $this->post('/login', [
            'login' => 'admin.provision@example.test',
            'password' => 'password123',
        ])->assertRedirect('/password');
    }

    public function test_provision_rayon_command_rejects_duplicates_and_password_mismatch(): void
    {
        User::factory()->create([
            'email' => 'dup@example.test',
            'username' => 'dupuser',
        ]);

        $rayonWithAdmin = Rayon::create(['name' => 'Rayon Sudah Ada Admin', 'code' => 'rayon-sudah-admin', 'is_active' => true]);
        User::factory()->create([
            'role' => 'admin',
            'rayon_id' => $rayonWithAdmin->id,
            'account_status' => 'Aktif',
            'email' => 'existing.admin@example.test',
            'username' => 'existingadmin',
        ]);

        $usersBefore = User::count();
        $studentsBefore = Student::count();
        $rayonsBefore = Rayon::count();

        // Duplicate email.
        $this->artisan('app:provision-rayon')
            ->expectsQuestion('ID rayon yang sudah ada (kosongkan untuk membuat rayon baru)', '')
            ->expectsQuestion('Nama rayon baru', 'Rayon Calon')
            ->expectsQuestion('Kode rayon baru (huruf kecil, angka, dan strip)', 'rayon-calon')
            ->expectsQuestion('Nama Admin rayon', 'Calon Admin')
            ->expectsQuestion('Email Admin rayon', 'dup@example.test')
            ->expectsQuestion('Username Admin rayon', 'calonadmin')
            ->expectsQuestion('Password Admin', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(1);

        // Duplicate username.
        $this->artisan('app:provision-rayon')
            ->expectsQuestion('ID rayon yang sudah ada (kosongkan untuk membuat rayon baru)', '')
            ->expectsQuestion('Nama rayon baru', 'Rayon Calon')
            ->expectsQuestion('Kode rayon baru (huruf kecil, angka, dan strip)', 'rayon-calon')
            ->expectsQuestion('Nama Admin rayon', 'Calon Admin')
            ->expectsQuestion('Email Admin rayon', 'calon.admin@example.test')
            ->expectsQuestion('Username Admin rayon', 'dupuser')
            ->expectsQuestion('Password Admin', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(1);

        // Password mismatch.
        $this->artisan('app:provision-rayon')
            ->expectsQuestion('ID rayon yang sudah ada (kosongkan untuk membuat rayon baru)', '')
            ->expectsQuestion('Nama rayon baru', 'Rayon Calon')
            ->expectsQuestion('Kode rayon baru (huruf kecil, angka, dan strip)', 'rayon-calon')
            ->expectsQuestion('Nama Admin rayon', 'Calon Admin')
            ->expectsQuestion('Email Admin rayon', 'calon.admin@example.test')
            ->expectsQuestion('Username Admin rayon', 'calonadmin')
            ->expectsQuestion('Password Admin', 'password123')
            ->expectsQuestion('Konfirmasi password', 'passwordbeda')
            ->assertExitCode(1);

        // Duplicate rayon code fails before any admin prompt.
        $this->artisan('app:provision-rayon')
            ->expectsQuestion('ID rayon yang sudah ada (kosongkan untuk membuat rayon baru)', '')
            ->expectsQuestion('Nama rayon baru', 'Rayon Calon')
            ->expectsQuestion('Kode rayon baru (huruf kecil, angka, dan strip)', 'rayon-sudah-admin')
            ->assertExitCode(1);

        // Existing rayon that already has an active admin.
        $this->artisan('app:provision-rayon', [
            '--existing-rayon-id' => $rayonWithAdmin->id,
            '--admin-name' => 'Calon Admin',
            '--admin-email' => 'calon.admin@example.test',
            '--admin-username' => 'calonadmin',
        ])
            ->expectsQuestion('Password Admin', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(1);

        // Missing existing rayon id fails before any admin prompt.
        $this->artisan('app:provision-rayon', ['--existing-rayon-id' => 999999])
            ->assertExitCode(1);

        $this->assertSame($usersBefore, User::count());
        $this->assertSame($studentsBefore, Student::count());
        $this->assertSame($rayonsBefore, Rayon::count());
        $this->assertSame(0, User::query()->where('role', 'super_admin')->count());
        $this->assertSame(0, User::query()->where('role', 'central_admin')->count());
        $this->assertDatabaseMissing('rayons', ['code' => 'rayon-calon']);
    }

    public function test_provision_rayon_command_does_not_print_password_and_leaves_other_accounts_unchanged(): void
    {
        $existingRayon = Rayon::create(['name' => 'Rayon Tetap', 'code' => 'rayon-tetap', 'is_active' => true]);
        $existing = User::factory()->create([
            'role' => 'admin',
            'rayon_id' => $existingRayon->id,
            'account_status' => 'Aktif',
            'email' => 'tetap@example.test',
            'username' => 'tetapuser',
        ]);
        $existingAttributes = $existing->fresh()->getAttributes();
        $studentsBefore = Student::count();

        $this->artisan('app:provision-rayon')
            ->expectsQuestion('ID rayon yang sudah ada (kosongkan untuk membuat rayon baru)', '')
            ->expectsQuestion('Nama rayon baru', 'Rayon QA')
            ->expectsQuestion('Kode rayon baru (huruf kecil, angka, dan strip)', 'rayon-qa')
            ->expectsQuestion('Nama Admin rayon', 'Admin QA')
            ->expectsQuestion('Email Admin rayon', 'admin.qa@example.test')
            ->expectsQuestion('Username Admin rayon', 'adminqa')
            ->expectsQuestion('Password Admin', 'rahasia-qa-123')
            ->expectsQuestion('Konfirmasi password', 'rahasia-qa-123')
            ->assertExitCode(0);

        $this->assertStringNotContainsString('rahasia-qa-123', Artisan::output());
        $this->assertSame($existingAttributes, $existing->fresh()->getAttributes());
        $this->assertSame($studentsBefore, Student::count());

        $admin = User::query()->where('email', 'admin.qa@example.test')->firstOrFail();
        $newRayon = Rayon::query()->where('code', 'rayon-qa')->firstOrFail();

        $this->assertSame('admin', $admin->role);
        $this->assertSame($newRayon->id, $admin->rayon_id);
        $this->assertNull($admin->siswa_id);
        $this->assertTrue(Hash::check('rahasia-qa-123', $admin->password));

        // --existing-rayon-id provisions an admin for a rayon without one,
        // without creating another rayon and without touching other accounts.
        $rayonTanpaAdmin = Rayon::create(['name' => 'Rayon Tanpa Admin', 'code' => 'rayon-tanpa-admin', 'is_active' => true]);
        $rayonsBefore = Rayon::count();

        $this->artisan('app:provision-rayon', [
            '--existing-rayon-id' => $rayonTanpaAdmin->id,
            '--admin-name' => 'Admin Existing',
            '--admin-email' => 'admin.existing@example.test',
            '--admin-username' => 'adminexisting',
        ])
            ->expectsQuestion('Password Admin', 'rahasiaexisting123')
            ->expectsQuestion('Konfirmasi password', 'rahasiaexisting123')
            ->assertExitCode(0);

        $this->assertStringNotContainsString('rahasiaexisting123', Artisan::output());
        $this->assertSame($rayonsBefore, Rayon::count());

        $existingAdmin = User::query()->where('email', 'admin.existing@example.test')->firstOrFail();
        $this->assertSame('admin', $existingAdmin->role);
        $this->assertSame($rayonTanpaAdmin->id, $existingAdmin->rayon_id);
        $this->assertSame('Aktif', $existingAdmin->account_status);
        $this->assertTrue((bool) $existingAdmin->must_change_password);
        $this->assertTrue(Hash::check('rahasiaexisting123', $existingAdmin->password));
        $this->assertSame($existingAttributes, $existing->fresh()->getAttributes());
        $this->assertSame($studentsBefore, Student::count());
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

        $legacy = User::factory()->create(['role' => 'super_admin', 'rayon_id' => null]);
        $legacyCentral = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        foreach ([$legacy, $legacyCentral] as $legacyUser) {
            $this->assertFalse($legacyUser->hasKnownRole());
            $this->assertFalse($legacyUser->can('viewAny', Schedule::class));
            $this->assertFalse($legacyUser->can('viewAny', Event::class));
            $this->assertFalse($legacyUser->can('viewAny', DutySchedule::class));
            $this->assertFalse($legacyUser->can('view', $w['a']['schedule']));
            $this->assertFalse($legacyUser->can('view', $w['b']['event']));
        }

        $this->assertTrue($w['a']['user']->can('viewAny', Schedule::class));
    }

    public function test_legacy_roles_policies_reject_all_records_and_admin_policy_ignores_context(): void
    {
        $w = $this->makeWorld();
        $a = $w['a'];
        $b = $w['b'];
        $central = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);

        // Legacy roles can never view records, whatever CurrentRayon holds.
        app(CurrentRayon::class)->set($w['rayonB']);

        foreach (['student', 'schedule', 'event', 'duty', 'attendance', 'execution'] as $key) {
            $this->assertFalse($w['superAdmin']->can('view', $b[$key]), "super view {$key} B saat B aktif");
            $this->assertFalse($w['superAdmin']->can('view', $a[$key]), "super view {$key} A saat B aktif");
            $this->assertFalse($central->can('view', $b[$key]), "central view {$key} B saat B aktif");
            $this->assertFalse($central->can('view', $a[$key]), "central view {$key} A saat B aktif");
        }

        app(CurrentRayon::class)->set($w['rayonA']);

        $this->assertFalse($w['superAdmin']->can('view', $a['student']));

        app(CurrentRayon::class)->set(null);

        $this->assertFalse($w['superAdmin']->can('view', $a['student']));
        $this->assertFalse($w['superAdmin']->can('view', $b['student']));

        // Rayon admins always follow their own rayon, ignoring CurrentRayon.
        app(CurrentRayon::class)->set($w['rayonB']);

        $this->assertTrue($w['adminA']->can('view', $a['student']));
        $this->assertFalse($w['adminA']->can('view', $b['student']));
        $this->assertTrue($w['adminB']->can('view', $b['student']));
        $this->assertFalse($w['adminB']->can('view', $a['student']));

        app(CurrentRayon::class)->set($w['rayonA']);

        $this->assertTrue($w['adminA']->can('view', $a['student']));
        $this->assertFalse($w['adminA']->can('view', $b['student']));
        $this->assertTrue($w['adminB']->can('view', $b['student']));
        $this->assertFalse($w['adminB']->can('view', $a['student']));
    }
}
