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

class StudentDirectoryProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Carbon\Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Dua rayon dengan siswa-siswanya, satu admin rayon, satu admin pusat,
     * dan satu super admin untuk pengujian cakupan Data Siswa per role.
     *
     * @return array<string, mixed>
     */
    private function makeWorld(): array
    {
        $rayonA = Rayon::create(['name' => 'Rayon Coba A', 'code' => 'coba-a', 'is_active' => true]);
        $rayonB = Rayon::create(['name' => 'Rayon Coba B', 'code' => 'coba-b', 'is_active' => true]);

        $adminA = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayonA->id]);
        $centralAdmin = User::factory()->create(['role' => 'central_admin', 'rayon_id' => null]);
        $superAdmin = User::factory()->create(['role' => 'super_admin', 'rayon_id' => null]);

        $makeStudentWithAccount = function (Rayon $rayon, string $nis, string $name, string $email, ?string $phone = null) {
            $user = User::factory()->create([
                'nis' => $nis,
                'email' => $email,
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
                'phone' => $phone,
            ]);

            $user->update(['siswa_id' => $student->id]);

            return ['user' => $user, 'student' => $student];
        };

        $viewer = $makeStudentWithAccount($rayonA, '800001', 'Siswa Penonton A', 'penonton-a@example.test');
        $peer = $makeStudentWithAccount($rayonA, '800002', 'Teman Serayon A', 'teman-a@example.test', '0812-SECRET-A2');
        $otherRayon = $makeStudentWithAccount($rayonB, '800003', 'Siswa Rayon B', 'siswa-b@example.test', '0812-SECRET-B');

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $tuesday = $monday->copy()->addDay();

        $peerRayonDuty = DutySchedule::create([
            'rayon_id' => $rayonA->id,
            'student_id' => $peer['student']->id,
            'type' => 'rayon',
            'day' => $monday->copy()->locale('id')->dayName,
            'rombel' => 'PPLG XI-1',
            'members' => $peer['student']->full_name,
            'is_active' => true,
        ]);

        DutyExecution::create([
            'siswa_id' => $peer['student']->id,
            'duty_schedule_id' => $peerRayonDuty->id,
            'type' => 'rayon',
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Sudah Piket',
            'recorded_by' => $adminA->id,
        ]);

        DutySchedule::create([
            'rayon_id' => $rayonA->id,
            'student_id' => $peer['student']->id,
            'type' => 'toilet',
            'day' => $tuesday->copy()->locale('id')->dayName,
            'rombel' => 'PPLG XI-1',
            'members' => $peer['student']->full_name,
            'is_active' => true,
        ]);

        return compact('rayonA', 'rayonB', 'adminA', 'centralAdmin', 'superAdmin', 'viewer', 'peer', 'otherRayon');
    }

    public function test_student_can_browse_same_rayon_directory_with_search_filter_and_pagination(): void
    {
        $w = $this->makeWorld();

        $this->actingAs($w['viewer']['user'])
            ->get('/students')
            ->assertOk()
            ->assertSee('Siswa Penonton A')
            ->assertSee('Teman Serayon A')
            ->assertDontSee('Sudah Piket')
            ->assertDontSee('Siswa Rayon B')
            ->assertDontSee('Tambah Siswa')
            ->assertDontSee('Manajemen Akun Siswa');

        $this->actingAs($w['viewer']['user'])
            ->get('/students?search=Teman%20Serayon&class_level=XI&major=PPLG')
            ->assertOk()
            ->assertSee('Teman Serayon A')
            ->assertDontSee('Siswa Penonton A');

        $this->actingAs($w['viewer']['user'])
            ->getJson('/students/search?q=Teman')
            ->assertOk()
            ->assertJsonFragment(['full_name' => 'Teman Serayon A'])
            ->assertJsonMissing(['full_name' => 'Siswa Rayon B']);

        Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '800099',
            'full_name' => 'Siswa Tanpa Akun',
            'class_level' => 'X',
            'rombel' => 'PPLG X-1',
            'major' => 'PPLG',
        ]);

        $this->actingAs($w['viewer']['user'])
            ->get('/students')
            ->assertOk()
            ->assertSee('Siswa Tanpa Akun')
            ->assertSee('Belum Memiliki Akun');

        for ($i = 1; $i <= 8; $i++) {
            Student::create([
                'rayon_id' => $w['rayonA']->id,
                'nis' => '80010'.$i,
                'full_name' => 'Siswa Tambahan '.$i,
                'class_level' => 'X',
                'rombel' => 'PPLG X-1',
                'major' => 'PPLG',
            ]);
        }

        $response = $this->actingAs($w['viewer']['user'])->get('/students')->assertOk();

        $this->assertSame(11, $response->viewData('students')->total());
        $this->assertSame(10, $response->viewData('students')->perPage());
        $this->assertTrue($response->viewData('students')->hasPages());

        $this->actingAs($w['viewer']['user'])
            ->get('/students?page=2')
            ->assertOk()
            ->assertViewHas('students', fn ($students) => $students->count() === 1);
    }

    public function test_student_cannot_crud_students_or_manage_accounts_via_ui_or_direct_requests(): void
    {
        $w = $this->makeWorld();
        $viewer = $w['viewer']['user'];
        $peer = $w['peer']['student'];

        $this->actingAs($viewer)->get('/students/create')->assertForbidden();

        $this->actingAs($viewer)->post('/students', [
            'nis' => '800099',
            'full_name' => 'Siswa Suntuikan',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ])->assertForbidden();

        $this->assertDatabaseMissing('students', ['nis' => '800099']);

        $this->actingAs($viewer)->get("/students/{$peer->id}/edit")->assertForbidden();

        $this->actingAs($viewer)->put("/students/{$peer->id}", [
            'nis' => $peer->nis,
            'full_name' => 'Nama Hasil Manipulasi',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ])->assertForbidden();

        $this->assertDatabaseHas('students', ['id' => $peer->id, 'full_name' => 'Teman Serayon A']);

        $this->actingAs($viewer)->delete("/students/{$w['viewer']['student']->id}")->assertForbidden();
        $this->actingAs($viewer)->delete("/students/{$peer->id}")->assertForbidden();

        $this->actingAs($viewer)->post("/students/{$peer->id}/account")->assertForbidden();
        $this->actingAs($viewer)->post("/students/{$peer->id}/reset-password")->assertForbidden();
        $this->actingAs($viewer)->post("/students/{$peer->id}/account/toggle-status")->assertForbidden();
        $this->actingAs($viewer)->post('/students/accounts/generate', ['student_ids' => [$peer->id]])->assertForbidden();
        $this->actingAs($viewer)->post('/duty-executions', [
            'duty_schedule_id' => 1,
            'execution_date' => Carbon::today()->format('Y-m-d'),
            'status' => 'Sudah Piket',
        ])->assertForbidden();

        $this->assertDatabaseHas('students', ['id' => $peer->id]);
    }

    public function test_student_can_view_same_rayon_peer_profile_without_sensitive_data_or_admin_actions(): void
    {
        $w = $this->makeWorld();
        $peer = $w['peer']['student'];

        $this->actingAs($w['viewer']['user'])
            ->get("/students/{$peer->id}")
            ->assertOk()
            ->assertSee('Teman Serayon A')
            ->assertSee('800002')
            ->assertSee('Rayon Coba A')
            ->assertDontSee('pelaksanaan piket minggu ini')
            ->assertDontSee('Sudah Piket')
            ->assertDontSee('Belum Piket')
            ->assertDontSee('0812-SECRET-A2')
            ->assertDontSee('teman-a@example.test')
            ->assertDontSee('Reset Password')
            ->assertDontSee('>Edit<', false)
            ->assertDontSee('>Hapus<', false)
            ->assertDontSee('Telepon')
            ->assertDontSee('Status Akun');
    }

    public function test_student_cannot_open_other_rayon_student_profile(): void
    {
        $w = $this->makeWorld();

        $this->actingAs($w['viewer']['user'])
            ->get("/students/{$w['otherRayon']['student']->id}")
            ->assertNotFound();

        $this->actingAs($w['viewer']['user'])
            ->getJson('/students/search?q=Siswa%20Rayon%20B')
            ->assertOk()
            ->assertJsonMissing(['full_name' => 'Siswa Rayon B']);
    }

    public function test_profile_saya_uses_logged_in_student_relation_and_is_read_only(): void
    {
        $w = $this->makeWorld();

        // Akun yang hanya tertaut melalui siswa_id (bukan students.user_id).
        $ownStudent = Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '800004',
            'full_name' => 'Siswa Pemilik Profil',
            'class_level' => 'XII',
            'rombel' => 'DKV XII-1',
            'major' => 'DKV',
            'phone' => '0813-SECRET-OWN',
        ]);

        $ownUser = User::factory()->create([
            'nis' => '800004',
            'role' => 'student',
            'rayon_id' => $w['rayonA']->id,
            'siswa_id' => $ownStudent->id,
        ]);

        $this->actingAs($ownUser)
            ->get('/profil-saya')
            ->assertOk()
            ->assertSee('Profil Saya')
            ->assertSee('Siswa Pemilik Profil')
            ->assertSee('800004')
            ->assertSee('Rayon Coba A')
            ->assertSee('0813-SECRET-OWN')
            ->assertDontSee('Teman Serayon A')
            ->assertDontSee('>Edit<', false)
            ->assertDontSee('>Hapus<', false);

        $this->actingAs($w['adminA'])->get('/profil-saya')->assertNotFound();
        $this->actingAs($w['centralAdmin'])->get('/profil-saya')->assertNotFound();
        $this->actingAs($w['superAdmin'])->get('/profil-saya')->assertNotFound();
    }

    public function test_student_can_view_rayon_and_toilet_duty_pages_read_only(): void
    {
        $w = $this->makeWorld();
        $viewer = $w['viewer']['user'];
        $peerDuty = DutySchedule::query()->where('student_id', $w['peer']['student']->id)->where('type', 'rayon')->firstOrFail();

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $tuesday = $monday->copy()->addDay();

        $this->actingAs($viewer)
            ->get('/piket-rayon?date='.$monday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Teman Serayon A')
            ->assertSee('Sudah Piket')
            ->assertDontSee('Siswa Rayon B')
            ->assertDontSee('Tambah Data Siswa Piket Rayon')
            ->assertDontSee('Tandai Semua Sudah Piket')
            ->assertDontSee('>Edit<', false)
            ->assertDontSee('>Hapus<', false);

        $this->actingAs($viewer)
            ->get('/piket-toilet?date='.$tuesday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Teman Serayon A')
            ->assertSee('Belum Piket')
            ->assertDontSee('Siswa Rayon B')
            ->assertDontSee('Tambah Data Siswa Piket Toilet')
            ->assertDontSee('>Edit<', false)
            ->assertDontSee('>Hapus<', false);

        // Seluruh endpoint mutasi piket menolak siswa di backend.
        $this->actingAs($viewer)->post('/duties', [
            'type' => 'rayon',
            'day' => 'Senin',
            'rombel' => 'PPLG XI-1',
            'members' => 'Manipulasi',
        ])->assertForbidden();

        $this->actingAs($viewer)->put("/duties/{$peerDuty->id}", [
            'type' => 'rayon',
            'day' => 'Senin',
            'rombel' => 'PPLG XI-1',
            'members' => 'Manipulasi',
        ])->assertForbidden();

        $this->actingAs($viewer)->delete("/duties/{$peerDuty->id}")->assertForbidden();

        $this->actingAs($viewer)->post('/piket-rayon/siswa', [
            'student_id' => $w['peer']['student']->id,
            'day' => 'Senin',
        ])->assertForbidden();

        $this->actingAs($viewer)->post('/piket-toilet/siswa', [
            'student_id' => $w['peer']['student']->id,
            'day' => 'Selasa',
        ])->assertForbidden();

        $this->actingAs($viewer)->post('/duty-executions/by-student', [
            'student_id' => $w['peer']['student']->id,
            'type' => 'rayon',
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Izin',
        ])->assertForbidden();

        $this->actingAs($viewer)->post('/duty-executions/mark-all', [
            'type' => 'rayon',
            'execution_date' => $monday->format('Y-m-d'),
        ])->assertForbidden();

        $this->assertDatabaseHas('duty_schedules', ['id' => $peerDuty->id, 'members' => 'Teman Serayon A']);
        $this->assertDatabaseHas('duty_executions', [
            'siswa_id' => $w['peer']['student']->id,
            'status' => 'Sudah Piket',
        ]);
    }

    public function test_dashboard_personal_duties_support_user_id_and_siswa_id_relations(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));
        \Carbon\Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        $w = $this->makeWorld();
        $wednesday = Carbon::parse('2026-12-09');

        // Akun A hanya tertaut melalui students.user_id (relasi student).
        $userA = User::factory()->create([
            'nis' => '800011', 'role' => 'student', 'rayon_id' => $w['rayonA']->id,
        ]);
        $studentA = Student::create([
            'rayon_id' => $w['rayonA']->id, 'user_id' => $userA->id, 'nis' => '800011',
            'full_name' => 'Siswa Relasi UserId', 'class_level' => 'XI',
            'rombel' => 'PPLG XI-1', 'major' => 'PPLG',
        ]);

        // Akun B hanya tertaut melalui users.siswa_id (relasi siswa).
        $studentB = Student::create([
            'rayon_id' => $w['rayonA']->id, 'nis' => '800012',
            'full_name' => 'Siswa Relasi SiswaId', 'class_level' => 'XI',
            'rombel' => 'PPLG XI-1', 'major' => 'PPLG',
        ]);
        $userB = User::factory()->create([
            'nis' => '800012', 'role' => 'student', 'rayon_id' => $w['rayonA']->id,
            'siswa_id' => $studentB->id,
        ]);

        $makeDutyToday = function (Student $student, string $status) use ($w, $wednesday) {
            $schedule = DutySchedule::create([
                'rayon_id' => $w['rayonA']->id,
                'student_id' => $student->id,
                'type' => 'rayon',
                'day' => $wednesday->copy()->locale('id')->dayName,
                'duty_date' => $wednesday->toDateString(),
                'rombel' => $student->rombel,
                'members' => $student->full_name,
                'is_active' => true,
            ]);

            DutyExecution::create([
                'siswa_id' => $student->id,
                'duty_schedule_id' => $schedule->id,
                'type' => 'rayon',
                'execution_date' => $wednesday->toDateString(),
                'status' => $status,
                'recorded_by' => $w['adminA']->id,
            ]);
        };

        $makeDutyToday($studentA, 'Izin');
        $makeDutyToday($studentB, 'Sudah Piket');

        $responseA = $this->actingAs($userA)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Piket Saya Hari Ini')
            ->assertSee('<span class="badge badge-sky">Izin</span>', false)
            ->assertDontSee('<span class="badge badge-emerald">Sudah Piket</span>', false);

        $this->assertSame($studentA->id, $responseA->viewData('personalStudent')->id);
        $this->assertCount(1, $responseA->viewData('personalDuties'));

        $responseB = $this->actingAs($userB)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Piket Saya Hari Ini')
            ->assertSee('<span class="badge badge-emerald">Sudah Piket</span>', false)
            ->assertDontSee('<span class="badge badge-sky">Izin</span>', false);

        $this->assertSame($studentB->id, $responseB->viewData('personalStudent')->id);
        $this->assertCount(1, $responseB->viewData('personalDuties'));

        // Kedua jalur sekaligus (viewer pada world tertaut dua arah ke
        // record yang sama) tetap menghasilkan satu siswa personal.
        $viewerStudent = $w['viewer']['student'];
        $viewerSchedule = DutySchedule::create([
            'rayon_id' => $w['rayonA']->id,
            'student_id' => $viewerStudent->id,
            'type' => 'toilet',
            'day' => $wednesday->copy()->locale('id')->dayName,
            'duty_date' => $wednesday->toDateString(),
            'rombel' => $viewerStudent->rombel,
            'members' => $viewerStudent->full_name,
            'is_active' => true,
        ]);
        DutyExecution::create([
            'siswa_id' => $viewerStudent->id,
            'duty_schedule_id' => $viewerSchedule->id,
            'type' => 'toilet',
            'execution_date' => $wednesday->toDateString(),
            'status' => 'Izin',
            'recorded_by' => $w['adminA']->id,
        ]);

        $responseBoth = $this->actingAs($w['viewer']['user'])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Piket Saya Hari Ini');

        $this->assertSame($viewerStudent->id, $responseBoth->viewData('personalStudent')->id);
        $this->assertCount(1, $responseBoth->viewData('personalDuties'));
    }

    public function test_weekly_duty_recap_counts_only_current_week_and_current_rayon(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));
        \Carbon\Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        $rayonA = Rayon::create(['name' => 'Rayon Rekap A', 'code' => 'rekap-a', 'is_active' => true]);
        $rayonB = Rayon::create(['name' => 'Rayon Rekap B', 'code' => 'rekap-b', 'is_active' => true]);
        $adminA = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayonA->id]);
        $superAdmin = User::factory()->create(['role' => 'super_admin', 'rayon_id' => null]);

        $monday = Carbon::parse('2026-12-07');
        $wednesday = Carbon::parse('2026-12-09');
        $previousMonday = Carbon::parse('2026-11-30');

        $makeStudent = function (Rayon $rayon, string $nis, string $name) {
            return Student::create([
                'rayon_id' => $rayon->id, 'nis' => $nis, 'full_name' => $name,
                'class_level' => 'XI', 'rombel' => 'PPLG XI-1', 'major' => 'PPLG',
            ]);
        };

        $studentOne = $makeStudent($rayonA, '800021', 'Siswa Rekap Satu');
        $studentTwo = $makeStudent($rayonA, '800022', 'Siswa Rekap Dua');
        $studentOther = $makeStudent($rayonB, '800023', 'Siswa Rekap Rayon Lain');

        $makeScheduleAndExecution = function (Student $student, Carbon $date, string $status) use ($adminA) {
            $schedule = DutySchedule::create([
                'rayon_id' => $student->rayon_id,
                'student_id' => $student->id,
                'type' => 'rayon',
                'day' => $date->copy()->locale('id')->dayName,
                'duty_date' => $date->toDateString(),
                'rombel' => $student->rombel,
                'members' => $student->full_name,
                'is_active' => true,
            ]);

            DutyExecution::create([
                'siswa_id' => $student->id,
                'duty_schedule_id' => $schedule->id,
                'type' => 'rayon',
                'execution_date' => $date->toDateString(),
                'status' => $status,
                'recorded_by' => $adminA->id,
            ]);

            return $schedule;
        };

        $makeScheduleAndExecution($studentOne, $monday, 'Sudah Piket');
        $makeScheduleAndExecution($studentTwo, $wednesday, 'Izin');
        $makeScheduleAndExecution($studentOther, $monday, 'Sudah Piket');

        // Pelaksanaan minggu sebelumnya untuk siswa yang sama: tidak
        // boleh ikut terhitung pada rekap minggu ini.
        $previousSchedule = DutySchedule::create([
            'rayon_id' => $rayonA->id,
            'student_id' => $studentOne->id,
            'type' => 'rayon',
            'day' => $previousMonday->copy()->locale('id')->dayName,
            'duty_date' => $previousMonday->toDateString(),
            'rombel' => $studentOne->rombel,
            'members' => $studentOne->full_name,
            'is_active' => true,
        ]);
        DutyExecution::create([
            'siswa_id' => $studentOne->id,
            'duty_schedule_id' => $previousSchedule->id,
            'type' => 'rayon',
            'execution_date' => $previousMonday->toDateString(),
            'status' => 'Sudah Piket',
            'recorded_by' => $adminA->id,
        ]);

        // week_start terisi otomatis oleh model dari execution_date.
        $executionOne = DutyExecution::query()
            ->where('siswa_id', $studentOne->id)
            ->whereDate('execution_date', $monday->toDateString())
            ->firstOrFail();
        $this->assertSame($monday->toDateString(), $executionOne->week_start->format('Y-m-d'));

        $expectedA = ['total' => 2, 'Sudah Piket' => 1, 'Belum Piket' => 0, 'Izin' => 1];

        $responseWednesday = $this->actingAs($adminA)
            ->get('/piket-rayon?date='.$wednesday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Siswa Rekap Dua')
            ->assertSee('<span class="badge badge-sky">Izin</span>', false)
            ->assertDontSee('Siswa Rekap Rayon Lain');

        $this->assertSame($expectedA, $responseWednesday->viewData('dutyRecap'));

        $responseMonday = $this->actingAs($adminA)
            ->get('/piket-rayon?date='.$monday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Siswa Rekap Satu')
            ->assertSee('<span class="badge badge-emerald">Sudah Piket</span>', false);

        $this->assertSame($expectedA, $responseMonday->viewData('dutyRecap'));

        $responseOther = $this->actingAs($superAdmin)
            ->withSession(['active_rayon_id' => $rayonB->id])
            ->get('/piket-rayon?date='.$wednesday->format('Y-m-d'))
            ->assertOk()
            ->assertDontSee('Siswa Rekap Satu');

        $this->assertSame(
            ['total' => 1, 'Sudah Piket' => 1, 'Belum Piket' => 0, 'Izin' => 0],
            $responseOther->viewData('dutyRecap'),
        );
    }

    public function test_admin_roles_manage_students_within_their_rayon_scope(): void
    {
        $w = $this->makeWorld();
        $peer = $w['peer']['student'];

        // Admin rayon: hanya rayonnya, dengan tombol pengelolaan.
        $this->actingAs($w['adminA'])
            ->get('/students')
            ->assertOk()
            ->assertSee('Tambah Siswa')
            ->assertSee('Teman Serayon A')
            ->assertDontSee('Siswa Rayon B')
            ->assertDontSee('Buat Akun')
            ->assertDontSee('Reset Password')
            ->assertDontSee('Generate Akun')
            ->assertDontSee('Manajemen Akun Siswa');

        $this->actingAs($w['adminA'])
            ->get("/students/{$peer->id}")
            ->assertOk()
            ->assertSee('Telepon')
            ->assertSee('0812-SECRET-A2');

        // Admin pusat: mengelola sesuai rayon aktif yang dipilih.
        $this->actingAs($w['centralAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->get('/students')
            ->assertOk()
            ->assertSee('Teman Serayon A')
            ->assertDontSee('Siswa Rayon B');

        $this->actingAs($w['centralAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->put("/students/{$peer->id}", [
                'nis' => $peer->nis,
                'full_name' => 'Teman Serayon A Revisi',
                'class_level' => 'XI',
                'rombel' => 'PPLG XI-1',
                'major' => 'PPLG',
            ])
            ->assertRedirect('/students');

        $this->assertDatabaseHas('students', ['id' => $peer->id, 'full_name' => 'Teman Serayon A Revisi']);

        // Super admin: profil di luar rayon aktif tidak dapat dibuka.
        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get('/students')
            ->assertOk()
            ->assertSee('Siswa Rayon B')
            ->assertDontSee('Teman Serayon A Revisi');

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonB']->id])
            ->get("/students/{$peer->id}")
            ->assertNotFound();

        $this->actingAs($w['superAdmin'])
            ->withSession(['active_rayon_id' => $w['rayonA']->id])
            ->get("/students/{$peer->id}")
            ->assertOk();
    }

    public function test_account_password_validation_create_update_and_kelola_akun(): void
    {
        $w = $this->makeWorld();
        $peer = $w['peer']['student'];
        $peerUser = $w['peer']['user'];
        $oldHash = $peerUser->password;

        // Update siswa yang sudah memiliki akun: email akun dikirim tanpa
        // password baru. Sebelum perbaikan ini, aturan yang sama dengan
        // create menolaknya dengan "account password is required when
        // account email is present"; kini password lama dipertahankan.
        $this->actingAs($w['adminA'])
            ->put("/students/{$peer->id}", [
                'nis' => $peer->nis,
                'full_name' => 'Teman Serayon A Terbaru',
                'class_level' => 'XI',
                'rombel' => 'PPLG XI-1',
                'major' => 'PPLG',
                'account_email' => $peerUser->email,
            ])
            ->assertRedirect('/students')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('students', ['id' => $peer->id, 'full_name' => 'Teman Serayon A Terbaru']);
        $this->assertSame($oldHash, $peerUser->fresh()->password);

        // Update siswa tanpa akun: mengisi email akun baru tetap wajib
        // disertai password, karena di situlah akun benar-benar dibuat.
        $noAccount = Student::create([
            'rayon_id' => $w['rayonA']->id,
            'nis' => '800031',
            'full_name' => 'Siswa Tanpa Akun Baru',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $this->actingAs($w['adminA'])
            ->put("/students/{$noAccount->id}", [
                'nis' => $noAccount->nis,
                'full_name' => 'Nama Tidak Berubah',
                'class_level' => 'XI',
                'rombel' => 'PPLG XI-1',
                'major' => 'PPLG',
                'account_email' => 'belum-ada@contoh.test',
            ])
            ->assertSessionHasErrors('account_password');

        $this->assertDatabaseHas('students', ['id' => $noAccount->id, 'full_name' => 'Siswa Tanpa Akun Baru']);

        // Create siswa dengan email akun baru tetap wajib password.
        $this->actingAs($w['adminA'])
            ->post('/students', [
                'nis' => '800032',
                'full_name' => 'Siswa Baru Tanpa Password',
                'class_level' => 'XI',
                'rombel' => 'PPLG XI-1',
                'major' => 'PPLG',
                'account_email' => 'baru@contoh.test',
            ])
            ->assertSessionHasErrors('account_password');

        $this->assertDatabaseMissing('students', ['nis' => '800032']);

        // Kelola Akun: edit nama/email/username sebagai super admin tanpa
        // field password sama sekali; password lama tetap valid.
        $this->actingAs($w['superAdmin'])
            ->put("/users/{$peerUser->id}", [
                'name' => 'Teman Serayon A Terbarui',
                'email' => 'teman-terbarui@contoh.test',
                'username' => 'temanterbarui',
                'nis' => $peerUser->nis,
            ])
            ->assertRedirect(route('users.index'));

        $peerUser->refresh();
        $this->assertSame('Teman Serayon A Terbarui', $peerUser->name);
        $this->assertSame('teman-terbarui@contoh.test', $peerUser->email);
        $this->assertSame('temanterbarui', $peerUser->username);
        $this->assertSame($oldHash, $peerUser->password);

        // RBAC existing: admin pusat tetap tidak dapat mengedit akun siswa
        // melalui Kelola Akun (hanya super admin).
        $this->actingAs($w['centralAdmin'])
            ->put("/users/{$peerUser->id}", [
                'name' => 'Tidak Berubah',
                'email' => 'teman-terbarui@contoh.test',
                'username' => 'temanterbarui',
                'nis' => $peerUser->nis,
            ])
            ->assertNotFound();

        $this->assertSame('Teman Serayon A Terbarui', $peerUser->fresh()->name);
    }
}
