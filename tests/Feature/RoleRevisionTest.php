<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Rayon;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RoleRevisionTest extends TestCase
{
    use RefreshDatabase;

    private function makeRayon(string $code): Rayon
    {
        return Rayon::create([
            'name' => 'Rayon '.ucwords(str_replace('-', ' ', $code)),
            'code' => $code,
            'is_active' => true,
        ]);
    }

    private function makeAdmin(Rayon $rayon, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'role' => 'admin',
            'rayon_id' => $rayon->id,
            'account_status' => 'Aktif',
            'must_change_password' => false,
        ], $attributes));
        $user->forceFill(['role' => 'admin'])->save();

        return $user;
    }

    private function makeStudentUser(Rayon $rayon): User
    {
        $student = Student::create([
            'rayon_id' => $rayon->id,
            'nis' => 'REV-'.fake()->unique()->numerify('######'),
            'full_name' => 'Siswa Revisi',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'rayon_id' => $rayon->id,
            'siswa_id' => $student->id,
            'account_status' => 'Aktif',
            'must_change_password' => false,
        ]);
        $user->forceFill(['role' => 'student'])->save();
        $student->update(['user_id' => $user->id]);

        return $user;
    }

    public function test_admin_without_rayon_is_blocked_from_dashboard(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'rayon_id' => null,
            'account_status' => 'Aktif',
            'must_change_password' => false,
        ]);
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAs($admin)->get('/dashboard')->assertForbidden();
    }

    public function test_legacy_global_roles_are_rejected(): void
    {
        foreach (['super_admin', 'central_admin'] as $legacyRole) {
            $legacy = User::factory()->create([
                'role' => $legacyRole,
                'rayon_id' => null,
                'account_status' => 'Aktif',
                'must_change_password' => false,
            ]);
            $legacy->forceFill(['role' => $legacyRole])->save();

            $this->actingAs($legacy)->get('/dashboard')->assertForbidden();
            $this->actingAs($legacy)->get('/students')->assertForbidden();
        }
    }

    public function test_second_active_admin_for_same_rayon_is_rejected_by_database(): void
    {
        $rayon = $this->makeRayon('rayon-satu');
        $this->makeAdmin($rayon);

        $this->expectException(QueryException::class);

        User::factory()->create([
            'role' => 'admin',
            'rayon_id' => $rayon->id,
            'account_status' => 'Aktif',
        ]);
    }

    public function test_admin_cannot_switch_rayon_and_global_routes_are_gone(): void
    {
        $rayonA = $this->makeRayon('rayon-a');
        $rayonB = $this->makeRayon('rayon-b');
        $admin = $this->makeAdmin($rayonA);

        $this->actingAs($admin)
            ->withSession(['active_rayon_id' => $rayonB->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee($rayonA->name)
            ->assertDontSee($rayonB->name);

        $this->actingAs($admin)->post('/rayon/switch', ['rayon_id' => $rayonB->id])->assertNotFound();
        $this->actingAs($admin)->get('/rayons')->assertNotFound();
        $this->actingAs($admin)->get("/users/rayon/{$rayonB->id}")->assertNotFound();
    }

    public function test_student_cannot_access_admin_management_pages(): void
    {
        $rayon = $this->makeRayon('rayon-siswa');
        $student = $this->makeStudentUser($rayon);

        $this->actingAs($student)->get('/users')->assertNotFound();
        $this->actingAs($student)->get('/students/create')->assertForbidden();
    }

    public function test_provision_rayon_creates_rayon_and_admin_and_rejects_second_admin(): void
    {
        $this->artisan('app:provision-rayon', [
            '--rayon-name' => 'Rayon Baru',
            '--rayon-code' => 'rayon-baru',
            '--admin-name' => 'Admin Baru',
            '--admin-email' => 'admin.baru@contoh.test',
            '--admin-username' => 'adminbaru',
        ])
            ->expectsQuestion('Password Admin', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(0);

        $rayon = Rayon::query()->where('code', 'rayon-baru')->firstOrFail();
        $admin = User::query()->where('email', 'admin.baru@contoh.test')->firstOrFail();

        $this->assertSame('admin', $admin->role);
        $this->assertSame($rayon->id, $admin->rayon_id);
        $this->assertTrue((bool) $admin->must_change_password);
        $this->assertTrue(Hash::check('password123', $admin->password));

        $this->artisan('app:provision-rayon', [
            '--existing-rayon-id' => $rayon->id,
            '--admin-name' => 'Admin Kedua',
            '--admin-email' => 'admin.kedua@contoh.test',
            '--admin-username' => 'adminkedua',
        ])
            ->expectsQuestion('Password Admin', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'admin.kedua@contoh.test']);
    }

    public function test_provision_rayon_attaches_admin_to_existing_rayon_without_admin(): void
    {
        $rayon = $this->makeRayon('rayon-lama');

        $this->artisan('app:provision-rayon', [
            '--existing-rayon-id' => $rayon->id,
            '--admin-name' => 'Admin Lama',
            '--admin-email' => 'admin.lama@contoh.test',
            '--admin-username' => 'adminlama',
        ])
            ->expectsQuestion('Password Admin', 'password123')
            ->expectsQuestion('Konfirmasi password', 'password123')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'email' => 'admin.lama@contoh.test',
            'role' => 'admin',
            'rayon_id' => $rayon->id,
        ]);
    }

    public function test_downloads_are_not_recorded_but_files_still_download(): void
    {
        Storage::fake('local');

        $rayon = $this->makeRayon('rayon-unduh');
        $admin = $this->makeAdmin($rayon);
        $student = $this->makeStudentUser($rayon);

        Storage::disk('local')->put('schedules/jadwal.pdf', 'isi jadwal');
        Storage::disk('local')->put('events/lampiran.pdf', 'isi lampiran');

        $schedule = Schedule::create([
            'rayon_id' => $rayon->id,
            'rombel' => 'PPLG XI-1',
            'title' => 'Jadwal Revisi',
            'file_path' => 'schedules/jadwal.pdf',
            'file_name' => 'jadwal.pdf',
            'uploaded_by' => $admin->id,
        ]);

        $event = Event::create([
            'rayon_id' => $rayon->id,
            'title' => 'Kegiatan Revisi',
            'location' => 'Aula',
            'description' => 'Kegiatan',
            'starts_at' => now()->addDay(),
            'attachment_path' => 'events/lampiran.pdf',
            'attachment_name' => 'lampiran.pdf',
            'created_by' => $admin->id,
            'is_published' => true,
        ]);

        $this->actingAs($student)->get("/schedules/{$schedule->id}/download")->assertOk();
        $this->actingAs($student)->get("/schedules/{$schedule->id}/download")->assertOk();
        $this->actingAs($student)->get("/events/{$event->id}/attachment")->assertOk();

        $this->assertFalse(Schema::hasTable('downloads'));
    }
}
