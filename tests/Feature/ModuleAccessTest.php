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
use App\Support\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ModuleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Carbon\Carbon::setTestNow();

        parent::tearDown();
    }

    private function defaultRayon(): Rayon
    {
        return Rayon::query()->where('code', 'cisarua-5')->firstOrFail();
    }

    private function makeAdmin(): User
    {
        return User::factory()->create(['role' => 'admin', 'rayon_id' => $this->defaultRayon()->id]);
    }

    private function makeStudent(): User
    {
        return User::factory()->create([
            'nis' => '99001',
            'role' => 'student',
            'rayon_id' => $this->defaultRayon()->id,
        ]);
    }

    private function occurrenceDate(string $day): string
    {
        $offsets = [
            'Senin' => 0,
            'Selasa' => 1,
            'Rabu' => 2,
            'Kamis' => 3,
            'Jumat' => 4,
            'Sabtu' => 5,
            'Minggu' => 6,
        ];

        return Carbon::today()->locale('id')
            ->startOfWeek(Carbon::MONDAY)
            ->addDays($offsets[$day] ?? 0)
            ->format('Y-m-d');
    }

    public function test_dashboard_displays_summary_for_authenticated_user(): void
    {
        $admin = $this->makeAdmin();
        Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '1001',
            'full_name' => 'Rani Putri',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);
        Event::create([
            'rayon_id' => $this->defaultRayon()->id,
            'title' => 'Rapat Rayon',
            'description' => 'Pembahasan kegiatan bulanan.',
            'starts_at' => now()->addDay(),
            'created_by' => $admin->id,
            'is_published' => true,
        ]);

        $this->actingAs($this->makeStudent())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Rapat Rayon');
    }

    public function test_admin_can_crud_students_and_student_can_search_and_filter(): void
    {
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $this->actingAs($admin)->post('/students', [
            'nis' => '2001',
            'full_name' => 'Dina Lestari',
            'class_level' => 'X',
            'rombel' => 'TJKT X-1',
            'major' => 'TJKT',
            'phone' => '0812345',
        ])->assertRedirect('/students');

        $student = Student::where('nis', '2001')->firstOrFail();

        $this->actingAs($admin)->put("/students/{$student->id}", [
            'nis' => '2001',
            'full_name' => 'Dina Lestari Updated',
            'class_level' => 'XI',
            'rombel' => 'TJKT XI-1',
            'major' => 'TJKT',
            'phone' => '08123456',
        ])->assertRedirect('/students');

        $student->update(['user_id' => $studentUser->id]);

        $otherStudent = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '2002',
            'full_name' => 'Siswa Lain',
            'class_level' => 'X',
            'rombel' => 'TJKT X-1',
            'major' => 'TJKT',
        ]);

        $this->actingAs($studentUser)
            ->get('/students?search=Dina&class_level=XI&major=TJKT')
            ->assertOk()
            ->assertSee('Dina Lestari Updated');

        $this->actingAs($studentUser)
            ->get("/students/{$student->id}")
            ->assertOk()
            ->assertSee('Dina Lestari Updated');

        $this->actingAs($studentUser)
            ->get("/students/{$otherStudent->id}")
            ->assertOk()
            ->assertSee('Siswa Lain');

        $this->actingAs($studentUser)
            ->delete("/students/{$student->id}")
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete("/students/{$student->id}")
            ->assertRedirect('/students');

        $this->assertDatabaseMissing('students', ['id' => $student->id]);
    }

    public function test_student_rombel_must_match_class_and_major(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post('/students', [
            'nis' => '777001',
            'full_name' => 'Siswa Rombel Salah',
            'class_level' => 'XI',
            'major' => 'DKV',
            'rombel' => 'PPLG XI-1',
        ])->assertSessionHasErrors('rombel');

        $this->assertDatabaseMissing('students', ['nis' => '777001']);

        $this->actingAs($admin)->post('/students', [
            'nis' => '777002',
            'full_name' => 'Siswa HTL',
            'class_level' => 'XII',
            'major' => 'HTL',
            'rombel' => 'HTL XII-3',
        ])->assertRedirect('/students');

        $this->assertDatabaseHas('students', [
            'nis' => '777002',
            'class_level' => 'XII',
            'major' => 'HTL',
            'rombel' => 'HTL XII-3',
        ]);
    }

    public function test_duplicate_nis_shows_indonesian_message(): void
    {
        $admin = $this->makeAdmin();

        Student::create([
            'nis' => '888001',
            'full_name' => 'Siswa Pertama',
            'class_level' => 'X',
            'rombel' => 'PPLG X-1',
            'major' => 'PPLG',
        ]);

        $this->actingAs($admin)
            ->from('/students/create')
            ->post('/students', [
                'nis' => '888001',
                'full_name' => 'Siswa Duplikat',
                'class_level' => 'X',
                'major' => 'PPLG',
                'rombel' => 'PPLG X-2',
            ])
            ->assertRedirect('/students/create')
            ->assertSessionHasErrors([
                'nis' => 'NIS sudah digunakan, mohon untuk mengisi NIS berbeda!',
            ]);
    }

    public function test_admin_can_upload_and_delete_schedule_and_student_can_download(): void
    {
        Storage::fake('local');

        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $file = UploadedFile::fake()->create('jadwal-pplg-11.pdf', 120, 'application/pdf');

        $this->actingAs($admin)->post('/schedules', [
            'rombel' => 'PPLG XI-1',
            'title' => 'Jadwal Semester Genap',
            'file' => $file,
        ])->assertRedirect('/schedules');

        $schedule = Schedule::firstOrFail();
        Storage::disk('local')->assertExists($schedule->file_path);

        $this->actingAs($studentUser)
            ->get("/schedules/{$schedule->id}/download")
            ->assertOk();

        $this->actingAs($studentUser)->post('/schedules', [])->assertForbidden();
        $this->actingAs($studentUser)->delete("/schedules/{$schedule->id}")->assertForbidden();

        $this->actingAs($admin)
            ->delete("/schedules/{$schedule->id}")
            ->assertRedirect('/schedules');

        Storage::disk('local')->assertMissing($schedule->file_path);
        $this->assertDatabaseMissing('schedules', ['id' => $schedule->id]);
    }

    public function test_admin_can_crud_duty_schedules_and_student_is_read_only(): void
    {
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $this->actingAs($admin)->post('/duties', [
            'type' => 'toilet',
            'day' => 'Selasa',
            'rombel' => 'DKV XI-1',
            'members' => 'Andi, Rina',
            'is_active' => '1',
        ])->assertRedirect('/piket-toilet?date='.$this->occurrenceDate('Selasa'));

        $duty = DutySchedule::firstOrFail();

        $linkedStudent = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '910099',
            'full_name' => 'Siswa Tertaut',
            'class_level' => 'XI',
            'rombel' => 'DKV XI-1',
            'major' => 'DKV',
        ]);

        $this->actingAs($studentUser)
            ->get('/duties?type=toilet&day=Selasa')
            ->assertOk()
            ->assertSee('Andi, Rina');

        $this->actingAs($admin)->get("/duties/{$duty->id}/edit")
            ->assertOk()
            ->assertSee('Edit Data Siswa Piket')
            ->assertSee('data-student-search', false);

        $this->actingAs($studentUser)->post('/duties', [])->assertForbidden();
        $this->actingAs($studentUser)->delete("/duties/{$duty->id}")->assertForbidden();

        $this->actingAs($admin)->put("/duties/{$duty->id}", [
            'student_id' => $linkedStudent->id,
            'type' => 'rayon',
            'day' => 'Rabu',
            'rombel' => 'DKV XI-1',
            'members' => 'Andi, Rina, Budi',
            'is_active' => '1',
        ])->assertRedirect('/piket-toilet?date='.$this->occurrenceDate('Rabu'));

        $this->assertDatabaseHas('duty_schedules', ['id' => $duty->id, 'student_id' => $linkedStudent->id, 'day' => 'Rabu']);

        $this->actingAs($admin)->get("/duties/{$duty->id}/edit")
            ->assertOk()
            ->assertSee('Edit Data Siswa Piket')
            ->assertSee('data-student-search', false);

        $this->actingAs($admin)->delete("/duties/{$duty->id}")->assertRedirect('/piket-toilet?date='.$this->occurrenceDate('Rabu'));
        $this->assertDatabaseMissing('duty_schedules', ['id' => $duty->id]);
    }

    public function test_admin_can_crud_student_duty_data_from_piket_pages(): void
    {
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '910001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $rina = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '910002',
            'full_name' => 'Rina Lestari',
            'class_level' => 'XI',
            'rombel' => 'DKV XI-2',
            'major' => 'DKV',
        ]);

        $this->actingAs($admin)->post('/piket-toilet/siswa', [
            'student_id' => $andi->id,
            'day' => 'Senin',
            'execution_status' => 'Sudah Piket',
            'duty_task' => 'Pel',
        ])->assertRedirect('/piket-toilet?date='.$this->occurrenceDate('Senin'));

        $duty = DutySchedule::where('type', 'toilet')->firstOrFail();

        $this->assertSame($andi->id, $duty->student_id);
        $this->assertDatabaseHas('duty_executions', [
            'siswa_id' => $andi->id,
            'type' => 'toilet',
            'status' => 'Sudah Piket',
        ]);
        $this->assertSame('Andi Pratama', $duty->members);
        $this->assertSame('PPLG XI-1', $duty->rombel);

        $this->actingAs($admin)->get('/piket-toilet?date='.Carbon::now()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Andi Pratama')
            ->assertSee('910001')
            ->assertSee('Pel')
            ->assertSee('Tugas Piket')
            ->assertSee('data-student-search', false)
            ->assertSee('name="student_id"', false)
            ->assertSee('Edit')
            ->assertSee('Hapus');

        $editPage = $this->actingAs($admin)->get("/duties/{$duty->id}/edit")
            ->assertOk()
            ->assertSee('Edit Data Siswa Piket Toilet')
            ->assertSee('Andi Pratama')
            ->assertSee('Pel')
            ->assertDontSee('>Rombel<', false);

        $html = $editPage->getContent();

        preg_match('~<a\s+href="[^"]*/piket-toilet"[^>]*class="([^"]*)"~s', $html, $toiletNav);
        preg_match('~<a\s+href="[^"]*/piket-rayon"[^>]*class="([^"]*)"~s', $html, $rayonNav);

        $this->assertStringContainsString('nav-item-active', $toiletNav[1] ?? '');
        $this->assertStringNotContainsString('nav-item-active', $rayonNav[1] ?? '');

        $this->actingAs($admin)->put("/duties/{$duty->id}", [
            'student_id' => $rina->id,
            'day' => 'Selasa',
            'duty_task' => 'Sapu',
            'is_active' => '1',
        ])->assertRedirect('/piket-toilet?date='.$this->occurrenceDate('Selasa'));

        $this->assertDatabaseHas('duty_schedules', [
            'id' => $duty->id,
            'student_id' => $rina->id,
            'day' => 'Selasa',
            'members' => 'Rina Lestari',
            'rombel' => 'DKV XI-2',
            'duty_task' => 'Sapu',
        ]);

        $this->actingAs($admin)->delete("/duties/{$duty->id}")->assertRedirect('/piket-toilet?date='.$this->occurrenceDate('Selasa'));
        $this->assertDatabaseMissing('duty_schedules', ['id' => $duty->id]);

        $this->actingAs($studentUser)->get('/piket-rayon')
            ->assertOk()
            ->assertDontSee('Tambah Siswa');
    }

    public function test_date_filter_on_piket_pages_only_shows_students_for_selected_date(): void
    {
        $admin = $this->makeAdmin();

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $tuesday = $monday->copy()->addDay();
        $wednesday = $monday->copy()->addDays(2);
        $saturday = $monday->copy()->addDays(5);

        foreach ([
            ['rayon', 'Senin', 'Siswa Rayon Senin'],
            ['rayon', 'Selasa', 'Siswa Rayon Selasa'],
            ['toilet', 'Senin', 'Siswa Toilet Senin'],
            ['toilet', 'Selasa', 'Siswa Toilet Selasa'],
        ] as [$type, $day, $name]) {
            DutySchedule::create([
                'rayon_id' => $this->defaultRayon()->id,
                'type' => $type,
                'day' => $day,
                'rombel' => 'PPLG XI-1',
                'members' => $name,
                'is_active' => true,
            ]);
        }

        DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'rayon',
            'day' => 'Selasa',
            'rombel' => 'Semua Rombel',
            'members' => 'Judul File Rayon Selasa',
            'file_path' => 'duties/jadwal-rayon.xlsx',
            'file_name' => 'jadwal-rayon.xlsx',
            'is_active' => true,
        ]);

        $rayonPage = $this->actingAs($admin)->get('/piket-rayon?date='.$monday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Siswa Rayon Senin')
            ->assertDontSee('Siswa Rayon Selasa')
            ->assertSee('Judul File Rayon Selasa')
            ->assertSee('<option value="Senin" selected>Senin</option>', false)
            ->assertSee('Rekap Pelaksanaan Piket');

        $this->actingAs($admin)->get('/piket-rayon?date='.$tuesday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Siswa Rayon Selasa')
            ->assertDontSee('Siswa Rayon Senin');

        $this->actingAs($admin)->get('/piket-rayon?day=Senin')
            ->assertOk()
            ->assertSee('Semua Hari')
            ->assertSee('<option value="Senin" selected>Senin</option>', false)
            ->assertSee('Siswa Rayon Senin')
            ->assertDontSee('Siswa Rayon Selasa');

        $this->actingAs($admin)->get('/piket-rayon?date=Sabtu')
            ->assertOk()
            ->assertSee('Siswa Rayon Senin')
            ->assertSee('Siswa Rayon Selasa');

        $this->actingAs($admin)->get('/piket-toilet?date='.$monday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Siswa Toilet Senin')
            ->assertDontSee('Siswa Toilet Selasa');

        $this->actingAs($admin)->get('/piket-toilet?date='.$wednesday->format('Y-m-d'))
            ->assertOk()
            ->assertDontSee('Siswa Toilet Senin')
            ->assertSee('Belum ada data siswa piket toilet.');

        $this->actingAs($admin)->get('/piket-toilet?date=Sabtu')
            ->assertOk()
            ->assertSee('Siswa Toilet Senin')
            ->assertSee('Siswa Toilet Selasa');

        $this->actingAs($admin)->get('/piket-rayon?date='.$saturday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Siswa Rayon Senin')
            ->assertSee('Siswa Rayon Selasa');

        $this->actingAs($admin)->get('/piket-rayon?day=semua')
            ->assertOk()
            ->assertSee('<option value="semua" selected>Semua Hari</option>', false)
            ->assertSee('Siswa Rayon Senin')
            ->assertSee('Siswa Rayon Selasa');

        $todayWeekday = Carbon::today()->locale('id')->dayName;
        $defaultOption = in_array($todayWeekday, ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'], true)
            ? '<option value="'.$todayWeekday.'" selected>'.$todayWeekday.'</option>'
            : '<option value="semua" selected>Semua Hari</option>';

        $this->actingAs($admin)->get('/piket-rayon')
            ->assertOk()
            ->assertSee($defaultOption, false);

        $this->assertStringContainsString('/piket-rayon', $rayonPage->getContent());
    }

    public function test_student_search_endpoint_returns_matching_students_for_authenticated_users(): void
    {
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '920001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '920002',
            'full_name' => 'Budi Santoso',
            'class_level' => 'X',
            'rombel' => 'TJKT X-1',
            'major' => 'TJKT',
        ]);

        $this->actingAs($admin)
            ->getJson('/students/search?q=Andi')
            ->assertOk()
            ->assertJsonFragment(['full_name' => 'Andi Pratama'])
            ->assertJsonMissing(['full_name' => 'Budi Santoso']);

        $this->actingAs($admin)
            ->getJson('/students/search?q=920002')
            ->assertOk()
            ->assertJsonFragment(['full_name' => 'Budi Santoso']);

        $this->actingAs($studentUser)
            ->getJson('/students/search?q=Andi')
            ->assertOk()
            ->assertJsonFragment(['full_name' => 'Andi Pratama']);
    }

    public function test_admin_can_crud_events_with_banner_and_student_is_read_only(): void
    {
        Storage::fake('local');

        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $banner = UploadedFile::fake()->image('banner.jpg', 800, 400);

        $this->actingAs($admin)->post('/events', [
            'title' => 'Lomba Kebersihan Rayon',
            'description' => 'Lomba antar rombel di Rayon Cisarua 5.',
            'starts_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'banner' => $banner,
            'is_published' => '1',
        ])->assertRedirect('/events');

        $event = Event::firstOrFail();
        Storage::disk('local')->assertExists($event->banner_path);

        $this->actingAs($studentUser)
            ->get('/events')
            ->assertOk()
            ->assertSee('Lomba Kebersihan Rayon');

        $this->actingAs($studentUser)
            ->get("/events/{$event->id}")
            ->assertOk()
            ->assertSee('Lomba antar rombel');

        $this->actingAs($studentUser)->get('/events/create')->assertForbidden();
        $this->actingAs($studentUser)->delete("/events/{$event->id}")->assertForbidden();

        $this->actingAs($admin)->delete("/events/{$event->id}")->assertRedirect('/events');
        Storage::disk('local')->assertMissing($event->banner_path);
        $this->assertDatabaseMissing('events', ['id' => $event->id]);
    }

    public function test_piket_rayon_and_toilet_routes_and_event_attachment_work(): void
    {
        Storage::fake('local');

        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'user_id' => $studentUser->id,
            'nis' => '930001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $budi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '930002',
            'full_name' => 'Budi Santoso',
            'class_level' => 'X',
            'rombel' => 'TJKT X-1',
            'major' => 'TJKT',
        ]);

        $toiletFile = UploadedFile::fake()->create('piket-toilet.xlsx', 200, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->actingAs($admin)->post('/duties/toilet/file', [
            'file' => $toiletFile,
            'notes' => 'Jadwal Toilet Oktober',
        ])->assertRedirect('/piket-toilet');

        $toiletDuty = DutySchedule::where('type', 'toilet')->whereNotNull('file_path')->firstOrFail();
        Storage::disk('local')->assertExists($toiletDuty->file_path);

        $this->actingAs($admin)->post('/piket-toilet/siswa', [
            'student_id' => $andi->id,
            'day' => 'Senin',
        ])->assertRedirect('/piket-toilet?date='.$this->occurrenceDate('Senin'));

        $this->assertDatabaseHas('duty_schedules', [
            'type' => 'toilet',
            'day' => 'Senin',
            'student_id' => $andi->id,
            'members' => 'Andi Pratama',
        ]);

        $this->actingAs($studentUser)
            ->get('/piket-toilet?date='.Carbon::now()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Jadwal Toilet Oktober')
            ->assertSee('Andi Pratama')
            ->assertSee('Unduh')
            ->assertDontSee('Buka');

        $this->actingAs($studentUser)
            ->get("/duties/{$toiletDuty->id}/download")
            ->assertOk();

        $rayonFile = UploadedFile::fake()->create('piket-rayon.xlsx', 200, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->actingAs($admin)->post('/duties/rayon/file', [
            'file' => $rayonFile,
            'notes' => 'Jadwal Rayon Oktober',
            'rombel' => 'PPLG XI-1',
        ])->assertRedirect('/piket-rayon');

        $rayonDuty = DutySchedule::where('type', 'rayon')->whereNotNull('file_path')->firstOrFail();
        Storage::disk('local')->assertExists($rayonDuty->file_path);

        $this->actingAs($admin)->get("/duties/{$rayonDuty->id}/edit")
            ->assertOk()
            ->assertSee('Edit Jadwal Piket')
            ->assertSee('Rombel');

        $this->actingAs($admin)->post('/piket-rayon/siswa', [
            'student_id' => $budi->id,
            'day' => 'Rabu',
        ])->assertRedirect('/piket-rayon?date='.$this->occurrenceDate('Rabu'));

        $this->assertDatabaseHas('duty_schedules', [
            'type' => 'rayon',
            'day' => 'Rabu',
            'student_id' => $budi->id,
            'members' => 'Budi Santoso',
        ]);

        $budiUser = User::factory()->create(['nis' => '99002', 'role' => 'student', 'rayon_id' => $this->defaultRayon()->id]);
        $budi->update(['user_id' => $budiUser->id]);

        $this->actingAs($budiUser)
            ->get('/piket-rayon?date='.Carbon::now()->startOfWeek(Carbon::MONDAY)->addDays(2)->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Jadwal Rayon Oktober')
            ->assertSee('Budi Santoso')
            ->assertSee('Unduh')
            ->assertDontSee('Buka');

        $this->actingAs($studentUser)
            ->get("/duties/{$rayonDuty->id}/download")
            ->assertOk();

        $attachment = UploadedFile::fake()->create('rundown.pdf', 100, 'application/pdf');
        $this->actingAs($admin)->post('/events', [
            'title' => 'Gathering Rayon',
            'location' => 'Aula',
            'description' => 'Acara kebersamaan.',
            'event_date' => now()->addDays(5)->format('Y-m-d'),
            'event_time' => '09:00',
            'attachment' => $attachment,
            'is_published' => '1',
        ])->assertRedirect('/events');

        $xlsxFile = UploadedFile::fake()->createWithContent('jadwal.xlsx', XlsxWriter::content(
            ['Hari', 'Jam', 'Mata Pelajaran'],
            [['Senin', '07:00', 'Pemrograman Web']],
        ));
        $this->actingAs($admin)->post('/schedules', [
            'title' => 'Jadwal XI-2 Sheets',
            'file' => $xlsxFile,
        ])->assertRedirect('/schedules');

        $csvSchedule = Schedule::where('title', 'Jadwal XI-2 Sheets')->firstOrFail();

        $this->actingAs($studentUser)
            ->get('/schedules')
            ->assertOk()
            ->assertSee('Unduh')
            ->assertSee('Lihat')
            ->assertDontSee('Buka');

        $this->actingAs($studentUser)
            ->get("/schedules/{$csvSchedule->id}/download")
            ->assertOk();

        $this->actingAs($studentUser)
            ->get("/schedules/{$csvSchedule->id}/preview")
            ->assertOk()
            ->assertSee('Pemrograman Web');

        $this->actingAs($admin)
            ->get("/schedules/{$csvSchedule->id}/edit")
            ->assertOk()
            ->assertSee('Jadwal XI-2 Sheets');

        $this->actingAs($admin)
            ->put("/schedules/{$csvSchedule->id}", [
                'title' => 'Jadwal XI-2 Updated',
            ])->assertRedirect('/schedules');

        $this->assertDatabaseHas('schedules', ['id' => $csvSchedule->id, 'title' => 'Jadwal XI-2 Updated']);

        $event = Event::where('title', 'Gathering Rayon')->firstOrFail();
        $this->actingAs($studentUser)
            ->get("/events/{$event->id}/attachment")
            ->assertOk();
    }

    public function test_downloading_schedule_succeeds_without_recording_download(): void
    {
        Storage::fake('local');

        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        Storage::disk('local')->put('schedules/jadwal.pdf', 'isi jadwal');

        $schedule = Schedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'rombel' => 'PPLG XI-1',
            'title' => 'Jadwal Semester Genap',
            'file_path' => 'schedules/jadwal.pdf',
            'file_name' => 'jadwal.pdf',
            'uploaded_by' => $admin->id,
        ]);

        $this->assertFalse(Schema::hasTable('downloads'));

        $this->get("/schedules/{$schedule->id}/download")->assertRedirect('/login');

        $download = $this->actingAs($studentUser)->get("/schedules/{$schedule->id}/download")->assertOk();
        $this->assertStringContainsString('jadwal.pdf', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('isi jadwal', $download->streamedContent());

        $this->actingAs($studentUser)->get("/schedules/{$schedule->id}/download")->assertOk();

        $this->actingAs($admin)
            ->get("/schedules/{$schedule->id}/download")
            ->assertOk();

        $this->assertFalse(Schema::hasTable('downloads'));

        $this->actingAs($studentUser)
            ->get('/schedules')
            ->assertOk()
            ->assertSee('Jadwal Semester Genap')
            ->assertDontSee('2 unduhan')
            ->assertDontSee('1 unduhan');
    }

    public function test_downloading_duty_file_succeeds_without_recording_download(): void
    {
        Storage::fake('local');

        $studentUser = $this->makeStudent();

        Storage::disk('local')->put('duties/piket.xlsx', 'isi piket');

        $duty = DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'rayon',
            'day' => 'Senin',
            'rombel' => 'PPLG XI-1',
            'members' => 'Jadwal Piket Rayon',
            'file_path' => 'duties/piket.xlsx',
            'file_name' => 'piket.xlsx',
            'is_active' => true,
        ]);

        $this->assertFalse(Schema::hasTable('downloads'));

        $download = $this->actingAs($studentUser)->get("/duties/{$duty->id}/download")->assertOk();
        $this->assertStringContainsString('piket.xlsx', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('isi piket', $download->streamedContent());

        $this->actingAs($studentUser)->get("/duties/{$duty->id}/download")->assertOk();

        $this->assertFalse(Schema::hasTable('downloads'));

        $this->actingAs($studentUser)
            ->get('/piket-rayon')
            ->assertOk()
            ->assertDontSee('1 unduhan');

        $this->actingAs($studentUser)
            ->get('/duties')
            ->assertOk()
            ->assertDontSee('1 unduhan');
    }

    public function test_admin_can_record_attendance_with_recap_and_unfilled_students(): void
    {
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '940001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $rina = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '940002',
            'full_name' => 'Rina Lestari',
            'class_level' => 'X',
            'rombel' => 'TJKT X-1',
            'major' => 'TJKT',
        ]);

        $today = now()->format('Y-m-d');

        $this->actingAs($studentUser)->post('/attendances', [
            'student_id' => $andi->id,
            'attendance_date' => $today,
            'category' => 'Hadir',
        ])->assertForbidden();

        $this->actingAs($admin)->post('/attendances', [
            'student_id' => $andi->id,
            'attendance_date' => $today,
            'category' => 'Hadir',
            'notes' => 'Masuk seperti biasa',
        ])->assertRedirect('/kehadiran-siswa?att_date='.$today);

        $this->assertDatabaseHas('student_attendances', [
            'siswa_id' => $andi->id,
            'category' => 'Hadir',
            'notes' => 'Masuk seperti biasa',
        ]);
        $this->assertSame($today, StudentAttendance::firstOrFail()->attendance_date->format('Y-m-d'));

        $this->actingAs($admin)->post('/attendances', [
            'student_id' => $andi->id,
            'attendance_date' => $today,
            'category' => 'Sakit',
        ])->assertSessionHasErrors('student_id');

        $this->assertDatabaseCount('student_attendances', 1);

        $this->actingAs($admin)
            ->get('/kehadiran-siswa')
            ->assertOk()
            ->assertSee('Kehadiran Siswa')
            ->assertSee('Rekap Kehadiran Siswa')
            ->assertSee('Data Kehadiran Siswa')
            ->assertSee('<span class="badge badge-emerald">Hadir</span>', false)
            ->assertSee('<span class="badge badge-neutral">Belum Diisi</span>', false)
            ->assertSee('Masuk seperti biasa')
            ->assertSee('bulk_search=Rina', false)
            ->assertSee('Input Kehadiran')
            ->assertSee('/kehadiran-siswa/input-massal', false)
            ->assertDontSee('Simpan Semua Kehadiran');

        $this->actingAs($admin)
            ->get('/kehadiran-siswa/input-massal?bulk_search='.urlencode('Andi Pratama'))
            ->assertOk()
            ->assertSee('name="attendances['.$andi->id.'][category]"', false)
            ->assertDontSee('id="form-kehadiran"', false);

        $this->actingAs($studentUser)
            ->get('/kehadiran-siswa')
            ->assertOk()
            ->assertSee('Kehadiran Siswa')
            ->assertDontSee('Input Kehadiran Siswa')
            ->assertDontSee('Input Kehadiran Massal')
            ->assertDontSee('/attendances/', false);
    }

    public function test_attendance_can_be_filtered_updated_and_deleted_without_touching_other_dates(): void
    {
        $admin = $this->makeAdmin();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '950001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $yesterday = now()->subDay();
        $today = now();

        $yesterdayAttendance = StudentAttendance::create([
            'siswa_id' => $andi->id,
            'attendance_date' => $yesterday->format('Y-m-d'),
            'category' => 'Hadir',
            'notes' => 'Keterangan hadir kemarin',
        ]);

        $todayAttendance = StudentAttendance::create([
            'siswa_id' => $andi->id,
            'attendance_date' => $today->format('Y-m-d'),
            'category' => 'Alfa',
            'notes' => 'Keterangan alfa unik',
        ]);

        $this->actingAs($admin)
            ->get('/kehadiran-siswa?att_date='.$yesterday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('<span class="badge badge-emerald">Hadir</span>', false)
            ->assertSee('Keterangan hadir kemarin')
            ->assertDontSee('Keterangan alfa unik');

        $this->actingAs($admin)
            ->get('/kehadiran-siswa?att_category=Alfa')
            ->assertOk()
            ->assertSee('<span class="badge bg-red-800 text-white">Alfa</span>', false)
            ->assertSee('Keterangan alfa unik');

        $this->actingAs($admin)
            ->get('/kehadiran-siswa?att_category=Hadir')
            ->assertOk()
            ->assertSee('Belum ada data siswa untuk filter ini.');

        $this->actingAs($admin)->put("/attendances/{$todayAttendance->id}", [
            'attendance_date' => $yesterday->format('Y-m-d'),
            'category' => 'Izin',
        ])->assertSessionHasErrors('siswa_id');

        $this->actingAs($admin)->put("/attendances/{$todayAttendance->id}", [
            'attendance_date' => $today->format('Y-m-d'),
            'category' => 'Izin',
            'notes' => 'Diubah menjadi izin',
        ])->assertRedirect('/kehadiran-siswa?att_date='.$today->format('Y-m-d'));

        $this->assertDatabaseHas('student_attendances', [
            'id' => $todayAttendance->id,
            'category' => 'Izin',
            'notes' => 'Diubah menjadi izin',
        ]);
        $this->assertDatabaseHas('student_attendances', [
            'id' => $yesterdayAttendance->id,
            'category' => 'Hadir',
        ]);

        $this->actingAs($admin)
            ->delete("/attendances/{$todayAttendance->id}")
            ->assertRedirect('/kehadiran-siswa?att_date='.$today->format('Y-m-d'));

        $this->assertDatabaseMissing('student_attendances', ['id' => $todayAttendance->id]);
        $this->assertDatabaseHas('student_attendances', ['id' => $yesterdayAttendance->id]);
    }

    public function test_admin_can_save_bulk_attendance_and_existing_records_are_updated(): void
    {
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '960001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $rina = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '960002',
            'full_name' => 'Rina Lestari',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $budi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '960003',
            'full_name' => 'Budi Santoso',
            'class_level' => 'X',
            'rombel' => 'TJKT X-1',
            'major' => 'TJKT',
        ]);

        $today = now()->format('Y-m-d');

        $this->actingAs($admin)
            ->get('/kehadiran-siswa/input-massal')
            ->assertOk()
            ->assertSee('Input Kehadiran</h1>', false)
            ->assertSee('Tandai Semua Hadir')
            ->assertSee('Simpan Semua Kehadiran')
            ->assertSee('name="attendances['.$andi->id.'][category]"', false);

        $this->actingAs($studentUser)->post('/attendances/bulk', [
            'attendance_date' => $today,
            'attendances' => [
                $andi->id => ['category' => 'Hadir'],
            ],
        ])->assertForbidden();

        $this->actingAs($studentUser)->get('/kehadiran-siswa/input-massal')->assertForbidden();

        $this->actingAs($admin)->post('/attendances/bulk', [
            'attendance_date' => $today,
            'attendances' => [
                $andi->id => ['category' => 'Hadir', 'notes' => 'Masuk'],
                $rina->id => ['category' => 'Sakit', 'notes' => 'Demam'],
                $budi->id => ['category' => ''],
            ],
        ])->assertRedirect('/kehadiran-siswa?att_date='.$today)
            ->assertSessionHas('success', 'Berhasil menyimpan kehadiran 2 siswa.');

        $this->assertDatabaseCount('student_attendances', 2);
        $this->assertDatabaseHas('student_attendances', [
            'siswa_id' => $andi->id,
            'category' => 'Hadir',
        ]);
        $this->assertDatabaseHas('student_attendances', [
            'siswa_id' => $rina->id,
            'category' => 'Sakit',
            'notes' => 'Demam',
        ]);

        $this->actingAs($admin)->post('/attendances/bulk', [
            'attendance_date' => $today,
            'attendances' => [
                $andi->id => ['category' => 'Izin'],
            ],
        ])->assertRedirect('/kehadiran-siswa?att_date='.$today);

        $this->assertDatabaseCount('student_attendances', 2);
        $this->assertDatabaseHas('student_attendances', [
            'siswa_id' => $andi->id,
            'category' => 'Izin',
        ]);
    }

    public function test_admin_can_mark_duty_execution_status_by_date_and_history_shows_recap(): void
    {

        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));
        \Carbon\Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'user_id' => $studentUser->id,
            'nis' => '970001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $yesterday = Carbon::now()->subDay();

        $schedule = DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'rayon',
            'day' => $monday->copy()->locale('id')->dayName,
            'rombel' => 'PPLG XI-1',
            'members' => 'Andi Pratama',
            'student_id' => $andi->id,
            'is_active' => true,
        ]);

        DutyExecution::create([
            'siswa_id' => $andi->id,
            'duty_schedule_id' => $schedule->id,
            'type' => 'rayon',
            'execution_date' => $yesterday->format('Y-m-d'),
            'status' => 'Sudah Piket',
            'notes' => 'Kemarin sudah piket',
        ]);

        $this->actingAs($studentUser)->post('/duty-executions', [
            'duty_schedule_id' => $schedule->id,
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Sudah Piket',
        ])->assertForbidden();

        $this->actingAs($admin)->post('/duty-executions', [
            'duty_schedule_id' => $schedule->id,
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Izin',
            'notes' => 'Izin lomba',
        ])->assertRedirect('/piket-rayon?date='.$monday->format('Y-m-d'));

        $this->actingAs($admin)->post('/duty-executions', [
            'duty_schedule_id' => $schedule->id,
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Sudah Piket',
            'notes' => 'Sudah selesai',
        ])->assertRedirect('/piket-rayon?date='.$monday->format('Y-m-d'));

        $this->assertSame(1, DutyExecution::query()
            ->where('siswa_id', $andi->id)
            ->where('type', 'rayon')
            ->whereDate('execution_date', $monday->format('Y-m-d'))
            ->count());
        $this->assertSame('Sudah selesai', DutyExecution::query()
            ->whereDate('execution_date', $monday->format('Y-m-d'))
            ->firstOrFail()
            ->notes);

        $this->actingAs($admin)
            ->get('/piket-rayon?date='.$monday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Rekap Pelaksanaan Piket')
            ->assertSee('<span class="badge badge-emerald">Sudah Piket</span>', false)
            ->assertSee('Sudah selesai');

        $this->actingAs($studentUser)
            ->get('/piket-rayon/riwayat')
            ->assertOk()
            ->assertSee('Riwayat Piket Rayon')
            ->assertSee('Kemarin sudah piket')
            ->assertDontSee('Sudah selesai');

        $this->actingAs($admin)
            ->get('/piket-rayon/riwayat?day=Senin')
            ->assertOk()
            ->assertSee('Sudah selesai');

        $this->actingAs($admin)
            ->get('/piket-rayon/riwayat?day=Senin&search=TidakAdaSiswa')
            ->assertOk()
            ->assertSee('Belum ada riwayat piket untuk filter ini.');
    }

    public function test_admin_can_attach_student_when_marking_execution_and_edit_history(): void
    {
        $admin = $this->makeAdmin();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '980001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);

        $schedule = DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'rayon',
            'day' => $monday->copy()->locale('id')->dayName,
            'rombel' => 'Semua Rombel',
            'members' => 'Budi Santoso, Ahmad Fauzi',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post('/duty-executions', [
            'duty_schedule_id' => $schedule->id,
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Sudah Piket',
        ])->assertSessionHasErrors('status');

        $this->actingAs($admin)->post('/duty-executions', [
            'duty_schedule_id' => $schedule->id,
            'student_id' => $andi->id,
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Belum Piket',
        ])->assertRedirect('/piket-rayon?date='.$monday->format('Y-m-d'));

        $this->assertSame($andi->id, $schedule->fresh()->student_id);
        $this->assertSame('Andi Pratama', $schedule->fresh()->members);

        $execution = DutyExecution::firstOrFail();

        $this->actingAs($admin)
            ->get('/piket-rayon/riwayat?day=Senin')
            ->assertOk()
            ->assertSee('Pilih Hari')
            ->assertSee('Andi Pratama')
            ->assertSee('<span class="badge badge-amber">Belum Piket</span>', false);

        $this->actingAs($admin)
            ->get("/duties/{$schedule->id}/edit?execution_date=".$monday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Status Pelaksanaan Piket')
            ->assertSee('<option value="Belum Piket" selected>Belum Piket</option>', false);

        $this->actingAs($admin)->put("/duty-executions/{$execution->id}", [
            'status' => 'Izin',
            'notes' => 'Diubah dari riwayat',
        ])->assertRedirect('/piket-rayon/riwayat?date='.$monday->format('Y-m-d'));

        $this->assertDatabaseHas('duty_executions', [
            'id' => $execution->id,
            'status' => 'Izin',
            'notes' => 'Diubah dari riwayat',
        ]);

        $this->actingAs($admin)
            ->delete("/duty-executions/{$execution->id}")
            ->assertRedirect('/piket-rayon/riwayat?date='.$monday->format('Y-m-d'));

        $this->assertDatabaseMissing('duty_executions', ['id' => $execution->id]);
    }

    public function test_admin_can_input_duty_execution_by_student_from_piket_page(): void
    {
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '990001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $tuesday = $monday->copy()->addDay();

        DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'rayon',
            'day' => $monday->copy()->locale('id')->dayName,
            'rombel' => 'PPLG XI-1',
            'members' => 'Andi Pratama',
            'student_id' => $andi->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get('/piket-rayon?date='.$monday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Status Pelaksanaan')
            ->assertDontSee('Simpan Status Pelaksanaan');

        $this->actingAs($studentUser)->post('/duty-executions/by-student', [
            'student_id' => $andi->id,
            'type' => 'rayon',
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Sudah Piket',
        ])->assertForbidden();

        $this->actingAs($admin)->post('/duty-executions/by-student', [
            'student_id' => $andi->id,
            'type' => 'rayon',
            'execution_date' => $tuesday->format('Y-m-d'),
            'status' => 'Sudah Piket',
        ])->assertSessionHasErrors('status');

        $this->actingAs($admin)->post('/duty-executions/by-student', [
            'student_id' => $andi->id,
            'type' => 'rayon',
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Sudah Piket',
            'notes' => 'Lewat panel atas',
        ])->assertRedirect('/piket-rayon?date='.$monday->format('Y-m-d'));

        $this->assertDatabaseHas('duty_executions', [
            'siswa_id' => $andi->id,
            'type' => 'rayon',
            'status' => 'Sudah Piket',
            'notes' => 'Lewat panel atas',
        ]);
    }

    public function test_merged_edit_form_saves_schedule_and_execution_together(): void
    {
        $admin = $this->makeAdmin();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '995001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);

        $schedule = DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'rayon',
            'day' => $monday->copy()->locale('id')->dayName,
            'rombel' => 'PPLG XI-1',
            'members' => 'Andi Pratama',
            'student_id' => $andi->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get("/duties/{$schedule->id}/edit")
            ->assertOk()
            ->assertSee('Perbarui Data Selengkapnya')
            ->assertSee('Keterangan Pelaksanaan')
            ->assertDontSee('Simpan Status Pelaksanaan');

        $this->actingAs($admin)->put("/duties/{$schedule->id}", [
            'student_id' => $andi->id,
            'day' => 'Selasa',
            'notes' => 'Jadwal baru',
            'is_active' => '1',
            'execution_date' => $monday->format('Y-m-d'),
            'execution_status' => 'Sudah Piket',
            'execution_notes' => 'Selesai tepat waktu',
        ])->assertRedirect('/piket-rayon?date='.$monday->format('Y-m-d'));

        $this->assertDatabaseHas('duty_schedules', [
            'id' => $schedule->id,
            'day' => 'Selasa',
            'notes' => 'Jadwal baru',
        ]);

        $this->assertDatabaseHas('duty_executions', [
            'siswa_id' => $andi->id,
            'type' => 'rayon',
            'status' => 'Sudah Piket',
            'notes' => 'Selesai tepat waktu',
        ]);
        $this->assertSame($monday->format('Y-m-d'), DutyExecution::firstOrFail()->execution_date->format('Y-m-d'));
    }

    public function test_duty_execution_status_resets_in_new_week_and_recap_is_weekly(): void
    {
        $admin = $this->makeAdmin();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '996001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $nextMonday = $monday->copy()->addWeek();

        $schedule = DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'rayon',
            'day' => $monday->copy()->locale('id')->dayName,
            'rombel' => 'PPLG XI-1',
            'members' => 'Andi Pratama',
            'student_id' => $andi->id,
            'is_active' => true,
        ]);

        DutyExecution::create([
            'siswa_id' => $andi->id,
            'duty_schedule_id' => $schedule->id,
            'type' => 'rayon',
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Sudah Piket',
            'notes' => 'Minggu ini sudah',
        ]);

        $this->assertSame($monday->format('Y-m-d'), DutyExecution::firstOrFail()->week_start->format('Y-m-d'));

        $this->actingAs($admin)
            ->get('/piket-rayon?date='.$monday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Ringkasan minggu')
            ->assertSee($monday->copy()->locale('id')->translatedFormat('d M Y'))
            ->assertSee('<span class="badge badge-emerald">Sudah Piket</span>', false)
            ->assertSee('Minggu ini sudah');

        $this->actingAs($admin)
            ->get('/piket-rayon?date='.$nextMonday->format('Y-m-d'))
            ->assertOk()
            ->assertSee('<span class="badge badge-amber">Belum Piket</span>', false)
            ->assertDontSee('Minggu ini sudah');
    }

    public function test_history_shows_scheduled_students_without_execution_and_filters(): void
    {
        $admin = $this->makeAdmin();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '997001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $rina = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '997002',
            'full_name' => 'Rina Lestari',
            'class_level' => 'X',
            'rombel' => 'TJKT X-1',
            'major' => 'TJKT',
        ]);

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);

        foreach ([$andi, $rina] as $student) {
            DutySchedule::create([
                'rayon_id' => $this->defaultRayon()->id,
                'type' => 'rayon',
                'day' => $monday->copy()->locale('id')->dayName,
                'rombel' => $student->rombel,
                'members' => $student->full_name,
                'student_id' => $student->id,
                'is_active' => true,
            ]);
        }

        DutyExecution::create([
            'siswa_id' => $rina->id,
            'type' => 'rayon',
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Sudah Piket',
            'notes' => 'Rina sudah piket',
        ]);

        $this->actingAs($admin)
            ->get('/piket-rayon/riwayat?day=Senin')
            ->assertOk()
            ->assertSee('Andi Pratama')
            ->assertSee('<span class="badge badge-amber">Belum Piket</span>', false)
            ->assertSee('Rina Lestari')
            ->assertSee('Rina sudah piket');

        $this->actingAs($admin)
            ->get('/piket-rayon/riwayat?day=Senin&search=997001')
            ->assertOk()
            ->assertSee('Andi Pratama')
            ->assertDontSee('Rina sudah piket');

        $this->actingAs($admin)
            ->get('/piket-rayon/riwayat?day=Senin&search=Rina')
            ->assertOk()
            ->assertSee('Rina Lestari')
            ->assertDontSee('Andi Pratama');

        $this->actingAs($admin)
            ->get('/piket-rayon/riwayat?search=997001')
            ->assertOk()
            ->assertSee('<option value="Senin" selected>Senin</option>', false)
            ->assertSee('Andi Pratama')
            ->assertSee('<span class="badge badge-amber">Belum Piket</span>', false)
            ->assertDontSee('Rina sudah piket');
    }

    public function test_student_profile_does_not_show_duty_information(): void
    {
        $studentUser = $this->makeStudent();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'user_id' => $studentUser->id,
            'nis' => '998001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $tuesday = $monday->copy()->addDay();

        $rayonSchedule = DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'rayon',
            'day' => $monday->copy()->locale('id')->dayName,
            'rombel' => 'PPLG XI-1',
            'members' => 'Andi Pratama',
            'student_id' => $andi->id,
            'is_active' => true,
        ]);

        DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'toilet',
            'day' => $tuesday->copy()->locale('id')->dayName,
            'rombel' => 'PPLG XI-1',
            'members' => 'Andi Pratama',
            'student_id' => $andi->id,
            'is_active' => true,
        ]);

        DutyExecution::create([
            'siswa_id' => $andi->id,
            'duty_schedule_id' => $rayonSchedule->id,
            'type' => 'rayon',
            'execution_date' => $monday->format('Y-m-d'),
            'status' => 'Sudah Piket',
            'notes' => 'Sudah disapu',
        ]);

        DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'rayon',
            'day' => 'Rabu',
            'rombel' => 'PPLG XI-1',
            'members' => 'Andi Pratama, Orang Lain',
            'is_active' => true,
        ]);

        $this->actingAs($this->makeAdmin())
            ->get('/students')
            ->assertOk()
            ->assertDontSee('Manajemen Akun Siswa')
            ->assertDontSee('Buat Akun')
            ->assertSee('Aktif');

        $this->actingAs($studentUser)
            ->get("/students/{$andi->id}")
            ->assertOk()
            ->assertSee('Profil Saya')
            ->assertDontSee('pelaksanaan piket minggu ini')
            ->assertDontSee('<span class="badge badge-emerald">Sudah Piket</span>', false)
            ->assertDontSee('<span class="badge badge-amber">Belum Piket</span>', false)
            ->assertDontSee('Sudah disapu');
    }

    public function test_dashboard_shows_today_attendance_and_personal_sections_for_student(): void
    {
        $admin = $this->makeAdmin();

        $andiUser = User::factory()->create(['nis' => '991001', 'role' => 'student', 'rayon_id' => $this->defaultRayon()->id]);

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'user_id' => $andiUser->id,
            'nis' => '991001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        StudentAttendance::create([
            'siswa_id' => $andi->id,
            'attendance_date' => Carbon::today()->format('Y-m-d'),
            'category' => 'Hadir',
            'recorded_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Kehadiran Hari Ini')
            ->assertSee('Belum Diisi');

        $this->actingAs($andiUser)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Piket Saya Hari Ini')
            ->assertDontSee('Kehadiran Saya Minggu Ini');
    }

    public function test_student_weekly_attendance_recap_moves_to_attendance_page_with_actual_counts(): void
    {
        $admin = $this->makeAdmin();

        $andiUser = User::factory()->create(['nis' => '995001', 'role' => 'student', 'rayon_id' => $this->defaultRayon()->id]);

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'user_id' => $andiUser->id,
            'nis' => '995001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);
        $rina = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '995002',
            'full_name' => 'Rina Lestari',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $monday = Carbon::today()->startOfWeek(Carbon::MONDAY);

        StudentAttendance::create([
            'siswa_id' => $andi->id,
            'attendance_date' => $monday->format('Y-m-d'),
            'category' => 'Hadir',
            'recorded_by' => $admin->id,
        ]);
        StudentAttendance::create([
            'siswa_id' => $andi->id,
            'attendance_date' => $monday->copy()->addDay()->format('Y-m-d'),
            'category' => 'Hadir',
            'recorded_by' => $admin->id,
        ]);
        StudentAttendance::create([
            'siswa_id' => $andi->id,
            'attendance_date' => $monday->copy()->addDays(2)->format('Y-m-d'),
            'category' => 'Sakit',
            'recorded_by' => $admin->id,
        ]);
        StudentAttendance::create([
            'siswa_id' => $andi->id,
            'attendance_date' => $monday->copy()->addDays(6)->format('Y-m-d'),
            'category' => 'Libur',
            'recorded_by' => $admin->id,
        ]);
        StudentAttendance::create([
            'siswa_id' => $andi->id,
            'attendance_date' => $monday->copy()->subWeek()->format('Y-m-d'),
            'category' => 'Alfa',
            'recorded_by' => $admin->id,
        ]);
        StudentAttendance::create([
            'siswa_id' => $rina->id,
            'attendance_date' => $monday->format('Y-m-d'),
            'category' => 'Hadir',
            'recorded_by' => $admin->id,
        ]);

        $this->actingAs($andiUser)
            ->get('/kehadiran-siswa')
            ->assertOk()
            ->assertSeeInOrder(['Rekap Kehadiran Siswa', 'Kehadiran Saya Minggu Ini', 'Total Hadir', 'Total Ketidakhadiran'])
            ->assertViewHas('attendanceWeekRecap', [
                'Hadir' => 2,
                'Izin' => 0,
                'Sakit' => 1,
                'PKL' => 0,
                'Dispensasi' => 0,
                'Alfa' => 0,
                'Libur' => 1,
            ]);

        $this->actingAs($admin)
            ->get('/kehadiran-siswa')
            ->assertOk()
            ->assertSee('Total Hadir')
            ->assertSee('Total Ketidakhadiran')
            ->assertSee('Rekap Kehadiran Minggu Ini')
            ->assertViewHas('attendanceWeekRecap', [
                'Hadir' => 3,
                'Izin' => 0,
                'Sakit' => 1,
                'PKL' => 0,
                'Dispensasi' => 0,
                'Alfa' => 0,
                'Libur' => 1,
            ]);
    }

    public function test_multi_rayon_foundation_default_rayon_and_relations(): void
    {
        $rayon = Rayon::query()->where('code', 'cisarua-5')->firstOrFail();

        $this->assertSame('Rayon Cisarua 5', $rayon->name);
        $this->assertTrue($rayon->is_active);

        $admin = $this->makeAdmin();
        $student = Student::create([
            'rayon_id' => $rayon->id,
            'nis' => '996001',
            'full_name' => 'Siswa Fondasi',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);
        $schedule = Schedule::create([
            'rayon_id' => $rayon->id,
            'rombel' => 'PPLG XI-1',
            'title' => 'Jadwal Fondasi',
            'uploaded_by' => $admin->id,
        ]);
        $event = Event::create([
            'rayon_id' => $rayon->id,
            'title' => 'Event Fondasi',
            'description' => 'Pengujian fondasi multi-rayon.',
            'starts_at' => now()->addDay(),
            'created_by' => $admin->id,
        ]);
        $duty = DutySchedule::create([
            'rayon_id' => $rayon->id,
            'student_id' => $student->id,
            'type' => 'rayon',
            'day' => 'Senin',
            'rombel' => 'PPLG XI-1',
            'members' => 'Siswa Fondasi',
        ]);

        $this->assertTrue($student->rayon->is($rayon));
        $this->assertTrue($rayon->students->contains($student));
        $this->assertTrue($schedule->rayon->is($rayon));
        $this->assertTrue($event->rayon->is($rayon));
        $this->assertTrue($duty->rayon->is($rayon));
    }

    public function test_resolve_rayon_assigns_admin_rayon_and_blocks_unlinked_student(): void
    {
        $rayon = $this->defaultRayon();
        $admin = $this->makeAdmin();

        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($admin->isStudent());
        $this->assertTrue($admin->hasKnownRole());

        $this->actingAs($admin)->get('/dashboard')->assertOk();

        $this->assertSame($rayon->id, app(CurrentRayon::class)->id());

        $unlinkedStudent = User::factory()->create(['role' => 'student', 'rayon_id' => null]);

        $this->actingAs($unlinkedStudent)->get('/dashboard')->assertForbidden();

        $inactiveRayon = Rayon::create([
            'name' => 'Rayon Nonaktif',
            'code' => 'nonaktif',
            'is_active' => false,
        ]);
        $inactiveAdmin = User::factory()->create(['role' => 'admin', 'rayon_id' => $inactiveRayon->id]);

        $this->actingAs($inactiveAdmin)->get('/dashboard')->assertForbidden();

        $this->actingAs($this->makeStudent())->get('/dashboard')->assertOk();

        $this->assertSame($rayon->id, app(CurrentRayon::class)->id());
    }

    public function test_users_resolve_only_own_rayon_regardless_of_session_active_rayon(): void
    {
        $defaultRayon = $this->defaultRayon();
        $rayonB = Rayon::create([
            'name' => 'Rayon B',
            'code' => 'rayon-b',
            'is_active' => true,
        ]);
        $admin = $this->makeAdmin();
        $adminB = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayonB->id]);
        $studentUser = $this->makeStudent();

        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->hasKnownRole());
        $this->assertTrue($studentUser->isStudent());
        $this->assertTrue($studentUser->hasKnownRole());

        // Session active_rayon_id is ignored: admin stays on own rayon.
        $this->actingAs($admin)
            ->withSession(['active_rayon_id' => $rayonB->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee($defaultRayon->name)
            ->assertDontSee($rayonB->name);

        $this->assertSame($defaultRayon->id, app(CurrentRayon::class)->id());

        // Admin of rayon B stays on rayon B even if session points elsewhere.
        $this->actingAs($adminB)
            ->withSession(['active_rayon_id' => $defaultRayon->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee($rayonB->name)
            ->assertDontSee($defaultRayon->name);

        $this->assertSame($rayonB->id, app(CurrentRayon::class)->id());

        // Student likewise resolves only own rayon regardless of session.
        $this->actingAs($studentUser)
            ->withSession(['active_rayon_id' => $rayonB->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee($defaultRayon->name)
            ->assertDontSee($rayonB->name);

        $this->assertSame($defaultRayon->id, app(CurrentRayon::class)->id());

        // Legacy super_admin role is no longer recognised and is rejected.
        $legacySuperAdmin = User::factory()->create(['role' => 'super_admin', 'rayon_id' => null]);

        $this->assertFalse($legacySuperAdmin->hasKnownRole());
        $this->assertFalse($legacySuperAdmin->isAdmin());
        $this->assertFalse($legacySuperAdmin->isStudent());

        $this->actingAs($legacySuperAdmin)->get('/dashboard')->assertForbidden();
    }

    public function test_current_rayon_scoped_binding_does_not_leak_between_requests(): void
    {
        $rayonA = $this->defaultRayon();
        $rayonB = Rayon::create([
            'name' => 'Rayon B',
            'code' => 'scoped-rayon-b',
            'is_active' => true,
        ]);
        $adminA = $this->makeAdmin();
        $adminB = User::factory()->create(['role' => 'admin', 'rayon_id' => $rayonB->id]);

        $this->actingAs($adminA)->get('/dashboard')->assertOk();

        $this->assertSame($rayonA->id, app(CurrentRayon::class)->id());

        $scopedInstance = app(CurrentRayon::class);

        app()->forgetScopedInstances();

        $this->assertNotSame($scopedInstance, app(CurrentRayon::class));
        $this->assertNull(app(CurrentRayon::class)->id());

        $this->actingAs($adminB)->get('/dashboard')->assertOk();

        $this->assertSame($rayonB->id, app(CurrentRayon::class)->id());

        // Session active_rayon_id is ignored; adminB still resolves own rayon.
        $this->actingAs($adminB)
            ->withSession(['active_rayon_id' => $rayonA->id])
            ->get('/dashboard')
            ->assertOk();

        $this->assertSame($rayonB->id, app(CurrentRayon::class)->id());

        app()->forgetScopedInstances();

        $this->assertNull(app(CurrentRayon::class)->id());

        $this->actingAs($adminB)->get('/dashboard')->assertOk();

        $this->assertSame($rayonB->id, app(CurrentRayon::class)->id());
    }

    public function test_student_profile_shows_attendance_recap(): void
    {
        $admin = $this->makeAdmin();

        $rina = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '992001',
            'full_name' => 'Rina Lestari',
            'class_level' => 'X',
            'rombel' => 'TJKT X-1',
            'major' => 'TJKT',
        ]);

        StudentAttendance::create([
            'siswa_id' => $rina->id,
            'attendance_date' => Carbon::today()->format('Y-m-d'),
            'category' => 'Hadir',
            'recorded_by' => $admin->id,
        ]);
        StudentAttendance::create([
            'siswa_id' => $rina->id,
            'attendance_date' => Carbon::today()->subDay()->format('Y-m-d'),
            'category' => 'Sakit',
            'notes' => 'Demam',
            'recorded_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get("/students/{$rina->id}")
            ->assertOk()
            ->assertSee('Rekap Kehadiran Siswa')
            ->assertSee('Hadir: 1')
            ->assertSee('Sakit: 1')
            ->assertSee('Demam')
            ->assertSee($admin->name);
    }

    public function test_admin_can_export_attendance_and_history_excel(): void
    {
        Storage::fake('local');

        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '993001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);

        StudentAttendance::create([
            'siswa_id' => $andi->id,
            'attendance_date' => Carbon::today()->format('Y-m-d'),
            'category' => 'Hadir',
            'recorded_by' => $admin->id,
        ]);

        $attendanceExport = $this->actingAs($admin)
            ->get('/kehadiran-siswa/export?att_date='.Carbon::today()->format('Y-m-d'))
            ->assertOk();
        $this->assertStringContainsString('Andi Pratama', $attendanceExport->streamedContent());

        $this->actingAs($studentUser)
            ->get('/kehadiran-siswa/export')
            ->assertForbidden();

        DutySchedule::create([
            'rayon_id' => $this->defaultRayon()->id,
            'type' => 'rayon',
            'day' => $monday->copy()->locale('id')->dayName,
            'rombel' => 'PPLG XI-1',
            'members' => 'Andi Pratama',
            'student_id' => $andi->id,
            'is_active' => true,
        ]);

        $historyExport = $this->actingAs($admin)
            ->get('/piket-rayon/riwayat/export?day=Senin')
            ->assertOk();
        $this->assertStringContainsString('Andi Pratama', $historyExport->streamedContent());
        $this->assertStringContainsString('Belum Piket', $historyExport->streamedContent());
    }

    public function test_admin_can_mark_all_duty_executions(): void
    {
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        $andi = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '994001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-9',
            'major' => 'PPLG',
        ]);
        $rina = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '994002',
            'full_name' => 'Rina Lestari',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-9',
            'major' => 'PPLG',
        ]);

        $monday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $dayName = $monday->copy()->locale('id')->dayName;

        foreach ([$andi, $rina] as $student) {
            DutySchedule::create([
                'rayon_id' => $this->defaultRayon()->id,
                'type' => 'rayon',
                'day' => $dayName,
                'rombel' => 'PPLG XI-9',
                'members' => $student->full_name,
                'student_id' => $student->id,
                'is_active' => true,
            ]);
        }

        $this->actingAs($studentUser)->post('/duty-executions/mark-all', [
            'type' => 'rayon',
            'execution_date' => $monday->format('Y-m-d'),
        ])->assertForbidden();

        $this->actingAs($admin)->post('/duty-executions/mark-all', [
            'type' => 'rayon',
            'execution_date' => $monday->format('Y-m-d'),
        ])->assertRedirect('/piket-rayon?date='.$monday->format('Y-m-d'));

        $this->assertDatabaseCount('duty_executions', 2);
        $this->assertDatabaseHas('duty_executions', [
            'siswa_id' => $andi->id,
            'status' => 'Sudah Piket',
            'recorded_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('duty_executions', [
            'siswa_id' => $rina->id,
            'status' => 'Sudah Piket',
        ]);
        $this->assertSame($dayName, DutySchedule::firstOrFail()->day);
    }

    public function test_admin_can_create_student_account_and_reset_password(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post('/students', [
            'nis' => '995001',
            'full_name' => 'Andi Pratama',
            'class_level' => 'XI',
            'major' => 'PPLG',
            'rombel' => 'PPLG XI-1',
            'account_email' => 'andi.baru@gmail.com',
            'account_password' => 'rahasia123',
        ])->assertRedirect('/students');

        $student = Student::where('nis', '995001')->firstOrFail();
        $this->assertNotNull($student->user_id);
        $this->assertDatabaseHas('users', [
            'id' => $student->user_id,
            'email' => 'andi.baru@gmail.com',
            'role' => 'student',
        ]);

        $oldHash = $student->user->password;

        $this->actingAs($admin)
            ->post("/students/{$student->id}/reset-password")
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'Password sementara'));

        $this->assertNotSame($oldHash, $student->user->fresh()->password);

        $other = Student::create([
            'rayon_id' => $this->defaultRayon()->id,
            'nis' => '995002',
            'full_name' => 'Rina Lestari',
            'class_level' => 'X',
            'rombel' => 'TJKT X-1',
            'major' => 'TJKT',
        ]);

        $this->actingAs($admin)
            ->post("/students/{$other->id}/reset-password")
            ->assertSessionHasErrors('password');
    }

    public function test_event_attachment_download_succeeds_without_recording_download(): void
    {
        Storage::fake('local');

        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudent();

        Storage::disk('local')->put('events/attachments/rundown.pdf', 'isi rundown');

        $event = Event::create([
            'rayon_id' => $this->defaultRayon()->id,
            'title' => 'Gathering Rayon',
            'description' => 'Acara kebersamaan.',
            'starts_at' => now()->addDay(),
            'attachment_path' => 'events/attachments/rundown.pdf',
            'attachment_name' => 'rundown.pdf',
            'created_by' => $admin->id,
            'is_published' => true,
        ]);

        $this->assertFalse(Schema::hasTable('downloads'));

        $download = $this->actingAs($studentUser)
            ->get("/events/{$event->id}/attachment")
            ->assertOk();
        $this->assertStringContainsString('rundown.pdf', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('isi rundown', $download->streamedContent());

        $this->actingAs($studentUser)
            ->get("/events/{$event->id}/attachment")
            ->assertOk();

        $this->actingAs($admin)
            ->get("/events/{$event->id}/attachment")
            ->assertOk();

        $this->assertFalse(Schema::hasTable('downloads'));
    }
}
