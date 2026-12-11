<?php

namespace Tests\Feature;

use App\Models\CashTransaction;
use App\Models\DutySchedule;
use App\Models\Rayon;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\User;
use App\Support\XlsxReader;
use App\Support\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RevisionFeatureTest extends TestCase
{
    use RefreshDatabase;

    private function rayon(): Rayon
    {
        return Rayon::query()->where('code', 'cisarua-5')->firstOrFail();
    }

    private function makeAdmin(?Rayon $rayon = null): User
    {
        return User::factory()->create(['role' => 'admin', 'rayon_id' => ($rayon ?? $this->rayon())->id]);
    }

    private function makeStudentUser(string $nis = '88001'): User
    {
        $student = Student::create([
            'rayon_id' => $this->rayon()->id,
            'nis' => $nis,
            'full_name' => 'Siswa Revisi',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        return User::factory()->create([
            'nis' => $nis,
            'role' => 'student',
            'rayon_id' => $this->rayon()->id,
            'siswa_id' => $student->id,
        ]);
    }

    private function makeStudent(string $nis, string $name, ?Rayon $rayon = null): Student
    {
        return Student::create([
            'rayon_id' => ($rayon ?? $this->rayon())->id,
            'nis' => $nis,
            'full_name' => $name,
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);
    }

    public function test_landing_page_has_smooth_scroll_targets_and_buttons(): void
    {
        $response = $this->get('/tentang')->assertOk();

        $response->assertSee('href="#fitur"', false)
            ->assertSee('href="#cara-penggunaan"', false)
            ->assertSee('Lihat Fitur')
            ->assertSee('Cara Penggunaannya')
            ->assertSee('id="fitur"', false)
            ->assertSee('id="cara-penggunaan"', false)
            ->assertSee('scroll-mt-24', false);

        $this->assertStringContainsString('scroll-behavior: smooth', file_get_contents(resource_path('css/app.css')));
        $this->assertStringContainsString('scroll-padding-top', file_get_contents(resource_path('css/app.css')));
    }

    public function test_each_student_can_have_a_different_duty_task_and_invalid_task_is_rejected(): void
    {
        Storage::fake('local');
        $admin = $this->makeAdmin();
        $andi = $this->makeStudent('990101', 'Andi Revisi');
        $rina = $this->makeStudent('990102', 'Rina Revisi');

        $this->actingAs($admin)->post('/piket-rayon/siswa', [
            'student_id' => $andi->id,
            'day' => 'Senin',
            'duty_task' => 'Pel',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/piket-rayon/siswa', [
            'student_id' => $rina->id,
            'day' => 'Senin',
            'duty_task' => 'Kaca',
        ])->assertRedirect();

        $this->assertDatabaseHas('duty_schedules', ['student_id' => $andi->id, 'duty_task' => 'Pel']);
        $this->assertDatabaseHas('duty_schedules', ['student_id' => $rina->id, 'duty_task' => 'Kaca']);

        $this->actingAs($admin)->post('/piket-rayon/siswa', [
            'student_id' => $andi->id,
            'day' => 'Selasa',
            'duty_task' => 'Menyapu Atap',
        ])->assertSessionHasErrors('duty_task');

        $monday = Carbon::today()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');

        $this->actingAs($admin)->get('/piket-rayon?date='.$monday)
            ->assertOk()
            ->assertSee('Tugas Piket')
            ->assertSee('Pel')
            ->assertSee('Kaca');

        $duty = DutySchedule::where('student_id', $andi->id)->firstOrFail();

        $this->actingAs($admin)->put("/duties/{$duty->id}", [
            'student_id' => $andi->id,
            'day' => 'Senin',
            'duty_task' => 'Sapu',
            'is_active' => '1',
        ])->assertRedirect();

        $this->assertSame('Sapu', $duty->fresh()->duty_task);
    }

    public function test_legacy_duty_notes_are_preserved_when_task_is_empty(): void
    {
        Storage::fake('local');
        $admin = $this->makeAdmin();
        $student = $this->makeStudent('990103', 'Siswa Lama');

        $duty = DutySchedule::create([
            'rayon_id' => $this->rayon()->id,
            'student_id' => $student->id,
            'type' => 'rayon',
            'day' => 'Senin',
            'rombel' => 'PPLG XI-1',
            'members' => 'Siswa Lama',
            'notes' => 'Pel',
            'is_active' => true,
        ]);

        $this->assertSame('Pel', $duty->fresh()->notes);

        $this->actingAs($admin)->get('/piket-rayon?day=semua')
            ->assertOk()
            ->assertSee('Pel');
    }

    public function test_admin_can_upload_multiple_xlsx_and_pdf_schedules_without_rombel_and_preview_them(): void
    {
        Storage::fake('local');
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudentUser();

        $xlsx = UploadedFile::fake()->createWithContent('jadwal-semester.xlsx', XlsxWriter::content(
            ['Hari', 'Mata Pelajaran'],
            [['Senin', 'Matematika Revisi'], ['Selasa', 'Bahasa Inggris']],
        ));
        $pdf = UploadedFile::fake()->create('jadwal-semester.pdf', 120, 'application/pdf');

        $this->actingAs($admin)->post('/schedules', [
            'files' => [$xlsx, $pdf],
        ])->assertRedirect('/schedules');

        $this->assertSame(2, Schedule::count());
        $this->assertDatabaseHas('schedules', ['title' => 'jadwal-semester', 'rombel' => null]);

        $xlsxSchedule = Schedule::where('file_name', 'jadwal-semester.xlsx')->firstOrFail();
        $pdfSchedule = Schedule::where('file_name', 'jadwal-semester.pdf')->firstOrFail();

        $this->actingAs($studentUser)->get('/schedules')
            ->assertOk()
            ->assertSee('Lihat')
            ->assertDontSee('name="rombel"', false);

        $this->actingAs($studentUser)->get("/schedules/{$xlsxSchedule->id}/preview")
            ->assertOk()
            ->assertSee('Matematika Revisi')
            ->assertSee('Bahasa Inggris');

        $this->actingAs($studentUser)->get("/schedules/{$pdfSchedule->id}/preview")
            ->assertOk()
            ->assertSee(route('schedules.file', $pdfSchedule), false);

        $this->actingAs($studentUser)->get("/schedules/{$pdfSchedule->id}/file")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($studentUser)->get("/schedules/{$xlsxSchedule->id}/download")
            ->assertOk();

        auth()->logout();

        $this->get("/schedules/{$xlsxSchedule->id}/preview")->assertRedirect('/login');
        $this->get("/schedules/{$pdfSchedule->id}/file")->assertRedirect('/login');
    }

    public function test_schedule_upload_rejects_unsupported_formats(): void
    {
        Storage::fake('local');
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post('/schedules', [
            'title' => 'Jadwal Word',
            'file' => UploadedFile::fake()->create('jadwal.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ])->assertSessionHasErrors('file');

        $this->assertDatabaseCount('schedules', 0);
    }

    public function test_schedule_preview_is_scoped_to_the_users_rayon(): void
    {
        Storage::fake('local');
        $admin = $this->makeAdmin();
        $otherRayon = Rayon::create(['name' => 'Rayon Lain', 'code' => 'lain-1', 'is_active' => true]);
        $otherAdmin = $this->makeAdmin($otherRayon);

        Storage::disk('local')->put('schedules/rahasia.xlsx', XlsxWriter::content(['Hari'], [['Rabu']]));

        $schedule = Schedule::create([
            'rayon_id' => $this->rayon()->id,
            'rombel' => null,
            'title' => 'Jadwal Rahasia',
            'file_path' => 'schedules/rahasia.xlsx',
            'file_name' => 'rahasia.xlsx',
            'uploaded_by' => $admin->id,
        ]);

        $this->actingAs($otherAdmin)->get("/schedules/{$schedule->id}/preview")->assertNotFound();
        $this->actingAs($otherAdmin)->get("/schedules/{$schedule->id}/file")->assertNotFound();
    }

    public function test_cash_income_expense_balance_and_rayon_isolation(): void
    {
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudentUser('88002');
        $otherRayon = Rayon::create(['name' => 'Rayon Kas Lain', 'code' => 'kas-lain', 'is_active' => true]);
        $otherAdmin = $this->makeAdmin($otherRayon);

        $this->actingAs($admin)->post('/uang-kas', [
            'type' => 'pemasukan',
            'amount' => 50000,
            'transaction_date' => '2026-12-01',
            'description' => 'Iuran kas revisi',
        ])->assertRedirect('/uang-kas');

        $this->actingAs($admin)->post('/uang-kas', [
            'type' => 'pengeluaran',
            'amount' => 15000,
            'transaction_date' => '2026-12-02',
            'description' => 'Beli sapu revisi',
        ])->assertRedirect('/uang-kas');

        $this->actingAs($otherAdmin)->post('/uang-kas', [
            'type' => 'pemasukan',
            'amount' => 999000,
            'transaction_date' => '2026-12-01',
            'description' => 'Iuran rayon lain',
        ])->assertRedirect('/uang-kas');

        $this->actingAs($admin)->get('/uang-kas')
            ->assertOk()
            ->assertSee('Rp50.000')
            ->assertSee('Rp15.000')
            ->assertSee('Rp35.000')
            ->assertSee('Iuran kas revisi')
            ->assertSee('Beli sapu revisi')
            ->assertDontSee('Iuran rayon lain')
            ->assertDontSee('Rp999.000');

        $this->actingAs($studentUser)->get('/uang-kas')
            ->assertOk()
            ->assertSee('Rp35.000')
            ->assertDontSee('Tambah Transaksi');

        $income = CashTransaction::where('description', 'Iuran kas revisi')->firstOrFail();

        $this->actingAs($studentUser)->post('/uang-kas', [
            'type' => 'pemasukan',
            'amount' => 1000,
            'transaction_date' => '2026-12-03',
            'description' => 'Siswa tidak boleh menambah',
        ])->assertForbidden();

        $this->actingAs($studentUser)->put("/uang-kas/{$income->id}", [
            'type' => 'pemasukan',
            'amount' => 1,
            'transaction_date' => '2026-12-01',
            'description' => 'Diedit siswa',
        ])->assertForbidden();

        $this->actingAs($otherAdmin)->get("/uang-kas/{$income->id}/edit")->assertNotFound();
        $this->actingAs($otherAdmin)->delete("/uang-kas/{$income->id}")->assertNotFound();

        $this->assertSame('Iuran kas revisi', $income->fresh()->description);
    }

    public function test_cash_admin_can_update_and_delete_and_validation_rejects_non_positive_amounts(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post('/uang-kas', [
            'type' => 'pemasukan',
            'amount' => 0,
            'transaction_date' => '2026-12-01',
            'description' => 'Nominal nol',
        ])->assertSessionHasErrors('amount');

        $this->actingAs($admin)->post('/uang-kas', [
            'type' => 'pemasukan',
            'amount' => 20000,
            'transaction_date' => '2026-12-01',
            'description' => 'Kas awal revisi',
        ])->assertRedirect('/uang-kas');

        $transaction = CashTransaction::firstOrFail();

        $this->actingAs($admin)->put("/uang-kas/{$transaction->id}", [
            'type' => 'pengeluaran',
            'amount' => 5000,
            'transaction_date' => '2026-12-05',
            'description' => 'Kas awal revisi diperbarui',
        ])->assertRedirect('/uang-kas');

        $this->assertDatabaseHas('cash_transactions', [
            'id' => $transaction->id,
            'type' => 'pengeluaran',
            'description' => 'Kas awal revisi diperbarui',
        ]);

        $this->actingAs($admin)->delete("/uang-kas/{$transaction->id}")->assertRedirect('/uang-kas');
        $this->assertDatabaseMissing('cash_transactions', ['id' => $transaction->id]);
    }

    public function test_cash_search_filters_transactions_but_balance_uses_all_transactions(): void
    {
        $admin = $this->makeAdmin();

        CashTransaction::create([
            'rayon_id' => $this->rayon()->id,
            'type' => 'pemasukan',
            'amount' => 40000,
            'transaction_date' => '2026-12-01',
            'description' => 'Iuran unik revisi',
            'recorded_by' => $admin->id,
        ]);
        CashTransaction::create([
            'rayon_id' => $this->rayon()->id,
            'type' => 'pengeluaran',
            'amount' => 10000,
            'transaction_date' => '2026-12-01',
            'description' => 'Konsumsi lain revisi',
            'recorded_by' => $admin->id,
        ]);

        $this->actingAs($admin)->get('/uang-kas?search=iuran%20unik')
            ->assertOk()
            ->assertSee('Iuran unik revisi')
            ->assertDontSee('Konsumsi lain revisi')
            ->assertSee('Rp30.000');
    }

    public function test_excel_exports_have_styled_headers_and_complete_data(): void
    {
        Storage::fake('local');
        $admin = $this->makeAdmin();
        $student = $this->makeStudent('990104', 'Hadiran Revisi');

        StudentAttendance::create([
            'siswa_id' => $student->id,
            'attendance_date' => Carbon::today()->format('Y-m-d'),
            'category' => 'Hadir',
            'recorded_by' => $admin->id,
        ]);

        $export = $this->actingAs($admin)
            ->get('/kehadiran-siswa/export?att_date='.Carbon::today()->format('Y-m-d'))
            ->assertOk();

        $content = $export->streamedContent();

        $this->assertStringStartsWith('PK', $content);
        $this->assertStringContainsString('FF2C6B4C', $content);
        $this->assertStringContainsString('Hadiran Revisi', $content);
        $this->assertStringContainsString('kehadiran-'.Carbon::today()->format('Y-m-d').'.xlsx', (string) $export->headers->get('Content-Disposition'));
    }

    public function test_student_duty_edit_preserves_legacy_notes_when_notes_field_is_absent(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent('990201', 'Siswa Notes Lama');

        $duty = DutySchedule::create([
            'rayon_id' => $this->rayon()->id,
            'student_id' => $student->id,
            'type' => 'rayon',
            'day' => 'Senin',
            'rombel' => 'PPLG XI-1',
            'members' => 'Siswa Notes Lama',
            'notes' => 'Bersih ruang rayon',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->put("/duties/{$duty->id}", [
            'student_id' => $student->id,
            'day' => 'Senin',
            'duty_task' => 'Sapu',
            'is_active' => '1',
        ])->assertRedirect();

        $this->assertSame('Sapu', $duty->fresh()->duty_task);
        $this->assertSame('Bersih ruang rayon', $duty->fresh()->notes);

        $this->actingAs($admin)->put("/duties/{$duty->id}", [
            'student_id' => $student->id,
            'day' => 'Selasa',
            'duty_task' => 'Kaca',
            'notes' => 'Catatan eksplisit baru',
            'is_active' => '1',
        ])->assertRedirect();

        $this->assertSame('Kaca', $duty->fresh()->duty_task);
        $this->assertSame('Catatan eksplisit baru', $duty->fresh()->notes);
    }

    public function test_schedule_upload_rejects_files_that_are_not_valid_xlsx_workbooks(): void
    {
        Storage::fake('local');
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post('/schedules', [
            'title' => 'XLSX Palsu',
            'file' => UploadedFile::fake()->create('palsu.xlsx', 100, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ])->assertSessionHasErrors('file');

        $zipPath = tempnam(sys_get_temp_dir(), 'rayonku-notworkbook-');
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $zip->addFromString('readme.txt', 'bukan workbook');
        $zip->close();

        $this->actingAs($admin)->post('/schedules', [
            'title' => 'ZIP Bukan Workbook',
            'file' => UploadedFile::fake()->createWithContent('arsip.xlsx', file_get_contents($zipPath)),
        ])->assertSessionHasErrors('file');

        unlink($zipPath);

        $this->assertDatabaseCount('schedules', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_xlsx_reader_rejects_oversized_decompressed_entries(): void
    {
        $zipPath = tempnam(sys_get_temp_dir(), 'rayonku-oversized-');
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('xl/workbook.xml', '<workbook><sheets><sheet sheetId="1"/></sheets></workbook>');
        $zip->addFromString('xl/worksheets/sheet1.xml', str_repeat('a', 21 * 1024 * 1024));
        $zip->close();

        try {
            XlsxReader::read($zipPath);
            $this->fail('Reader seharusnya menolak entri yang melebihi batas dekompresi.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('batas', $exception->getMessage());
        } finally {
            unlink($zipPath);
        }
    }

    public function test_schedule_preview_handles_corrupt_xlsx_without_internal_errors(): void
    {
        Storage::fake('local');
        $admin = $this->makeAdmin();
        $studentUser = $this->makeStudentUser('88003');

        Storage::disk('local')->put('schedules/rusak.xlsx', 'ini bukan file zip sama sekali');

        $schedule = Schedule::create([
            'rayon_id' => $this->rayon()->id,
            'rombel' => null,
            'title' => 'Jadwal Rusak',
            'file_path' => 'schedules/rusak.xlsx',
            'file_name' => 'rusak.xlsx',
            'uploaded_by' => $admin->id,
        ]);

        $this->actingAs($studentUser)->get("/schedules/{$schedule->id}/preview")
            ->assertOk()
            ->assertSee('tidak dapat dibaca')
            ->assertDontSee('RuntimeException')
            ->assertDontSee('ZipArchive');
    }

    public function test_schedule_update_replaces_file_and_invalid_replacement_preserves_old_file(): void
    {
        Storage::fake('local');
        $admin = $this->makeAdmin();

        Storage::disk('local')->put('schedules/lama.pdf', 'isi lama');

        $schedule = Schedule::create([
            'rayon_id' => $this->rayon()->id,
            'rombel' => null,
            'title' => 'Jadwal Lama',
            'file_path' => 'schedules/lama.pdf',
            'file_name' => 'lama.pdf',
            'uploaded_by' => $admin->id,
        ]);

        $this->actingAs($admin)->put("/schedules/{$schedule->id}", [
            'title' => 'Jadwal Lama',
            'file' => UploadedFile::fake()->create('pengganti.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ])->assertSessionHasErrors('file');

        $schedule->refresh();
        $this->assertSame('schedules/lama.pdf', $schedule->file_path);
        Storage::disk('local')->assertExists('schedules/lama.pdf');
        $this->assertSame('isi lama', Storage::disk('local')->get('schedules/lama.pdf'));

        $this->actingAs($admin)->put("/schedules/{$schedule->id}", [
            'title' => 'Jadwal Baru',
            'file' => UploadedFile::fake()->create('baru.pdf', 120, 'application/pdf'),
        ])->assertRedirect('/schedules');

        $schedule->refresh();
        $this->assertSame('Jadwal Baru', $schedule->title);
        $this->assertSame('baru.pdf', $schedule->file_name);
        Storage::disk('local')->assertExists($schedule->file_path);
        Storage::disk('local')->assertMissing('schedules/lama.pdf');
    }

    public function test_cash_totals_use_decimal_precision_for_large_amounts(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post('/uang-kas', [
            'type' => 'pemasukan',
            'amount' => '123456789.12',
            'transaction_date' => '2026-12-01',
            'description' => 'Pemasukan besar presisi',
        ])->assertRedirect('/uang-kas');

        $this->actingAs($admin)->post('/uang-kas', [
            'type' => 'pengeluaran',
            'amount' => '0.10',
            'transaction_date' => '2026-12-01',
            'description' => 'Pengeluaran kecil presisi',
        ])->assertRedirect('/uang-kas');

        $this->actingAs($admin)->get('/uang-kas')
            ->assertOk()
            ->assertSee('Rp123.456.789,12')
            ->assertSee('Rp0,10')
            ->assertSee('Rp123.456.789,02');
    }
}
