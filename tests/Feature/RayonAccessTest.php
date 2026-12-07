<?php

namespace Tests\Feature;

use App\Models\DutyExecution;
use App\Models\DutySchedule;
use App\Models\Event;
use App\Models\Rayon;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\User;
use App\Support\CurrentRayon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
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

        $this->assertSame(1, $responseSuper->viewData('totalStudents'));
        $this->assertSame([$w['b']['event']->id], $responseSuper->viewData('upcomingEvents')->pluck('id')->all());
        $this->assertSame($w['rayonB']->id, app(CurrentRayon::class)->id());

        $responseStudent = $this->actingAs($w['a']['user'])->get('/dashboard')->assertOk();

        $this->assertSame(2, $responseStudent->viewData('totalStudents'));
        $this->assertSame([$w['a']['event']->id], $responseStudent->viewData('upcomingEvents')->pluck('id')->all());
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
            ->assertRedirect('/students/'.$w['a']['student']->id);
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
