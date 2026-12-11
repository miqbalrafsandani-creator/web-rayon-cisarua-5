<?php

namespace Tests\Feature;

use App\Models\Rayon;
use App\Models\RayonGroup;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function makeRayon(string $code, string $name, bool $active = true): Rayon
    {
        return Rayon::create([
            'name' => $name,
            'code' => $code,
            'is_active' => $active,
        ]);
    }

    private function makeStudentUser(Rayon $rayon): array
    {
        $student = Student::create([
            'rayon_id' => $rayon->id,
            'nis' => '777001',
            'full_name' => 'Siswa Tetap',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'rayon_id' => $rayon->id,
            'siswa_id' => $student->id,
            'nis' => $student->nis,
            'username' => $student->nis,
            'account_status' => 'Aktif',
            'must_change_password' => false,
        ]);
        $user->forceFill(['role' => 'student'])->save();
        $student->update(['user_id' => $user->id]);

        return [$student, $user];
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Admin Baru',
            'username' => 'adminbaru',
            'email' => 'adminbaru@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'rayon_name' => 'Rayon Baru Uji',
        ], $overrides);
    }

    public function test_guest_can_open_admin_registration_page_without_existing_rayon_dropdown(): void
    {
        $existing = $this->makeRayon('rayon-ada', 'Rayon Sudah Ada');
        $group = RayonGroup::create(['name' => 'Kelompok Uji']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Daftar sebagai Siswa')
            ->assertSee('Daftar sebagai Admin');

        $this->get('/register/admin')
            ->assertOk()
            ->assertSee('Buat Akun Admin')
            ->assertSee('Nama Lengkap')
            ->assertSee('Username')
            ->assertSee('Email')
            ->assertSee('Nama Rayon')
            ->assertSee('Kelompok Rayon')
            ->assertSee($group->name)
            ->assertSee('Konfirmasi Password')
            ->assertDontSee('name="rayon_id"', false)
            ->assertDontSee($existing->name)
            ->assertSee('href="'.route('login').'"', false);
    }

    public function test_admin_registration_creates_new_rayon_and_admin_account(): void
    {
        $group = RayonGroup::create(['name' => 'Kelompok Uji']);
        $rayonCountBefore = Rayon::count();

        $this->post('/register/admin', $this->payload(['rayon_group_id' => $group->id]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $this->assertSame($rayonCountBefore + 1, Rayon::count());

        $rayon = Rayon::query()->where('name', 'Rayon Baru Uji')->firstOrFail();
        $this->assertNotEmpty($rayon->code);
        $this->assertTrue($rayon->is_active);
        $this->assertSame($group->id, $rayon->rayon_group_id);

        $admin = User::query()->where('email', 'adminbaru@example.test')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertSame($rayon->id, $admin->rayon_id);
        $this->assertSame('Admin Baru', $admin->name);
        $this->assertSame('adminbaru', $admin->username);
        $this->assertNull($admin->siswa_id);
        $this->assertNull($admin->nis);
        $this->assertTrue(Hash::check('password123', $admin->password));
        $this->assertNotSame('password123', $admin->password);
        $this->assertFalse((bool) $admin->must_change_password);

        $this->post('/login', [
            'login' => 'adminbaru',
            'password' => 'password123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($admin);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee($rayon->name);
    }

    public function test_admin_registration_without_rayon_group_succeeds(): void
    {
        $this->post('/register/admin', $this->payload())->assertRedirect(route('login'));

        $rayon = Rayon::query()->where('name', 'Rayon Baru Uji')->firstOrFail();
        $this->assertNull($rayon->rayon_group_id);
    }

    public function test_existing_rayon_without_admin_is_reused_without_creating_new_rayon(): void
    {
        $group = RayonGroup::create(['name' => 'Kelompok Asli']);
        $otherGroup = RayonGroup::create(['name' => 'Kelompok Lain']);
        $existing = Rayon::create([
            'name' => 'Rayon Baru Uji',
            'code' => 'rayon-baru-uji',
            'is_active' => true,
            'rayon_group_id' => $group->id,
        ]);
        $rayonCountBefore = Rayon::count();

        $this->post('/register/admin', $this->payload(['rayon_group_id' => $otherGroup->id]))
            ->assertRedirect(route('login'));

        $this->assertSame($rayonCountBefore, Rayon::count());
        $this->assertSame(1, Rayon::query()->where('name', 'Rayon Baru Uji')->count());

        // The existing rayon's data is left untouched.
        $this->assertSame('rayon-baru-uji', $existing->fresh()->code);
        $this->assertSame($group->id, $existing->fresh()->rayon_group_id);

        $admin = User::query()->where('email', 'adminbaru@example.test')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertSame($existing->id, $admin->rayon_id);
    }

    public function test_existing_rayon_with_admin_is_rejected_with_exact_message(): void
    {
        $rayon = $this->makeRayon('rayon-baru-uji', 'Rayon Baru Uji');
        $existingAdmin = User::factory()->create([
            'role' => 'admin',
            'rayon_id' => $rayon->id,
            'account_status' => 'Aktif',
            'must_change_password' => false,
        ]);
        $existingAdmin->forceFill(['role' => 'admin'])->save();
        $rayonCountBefore = Rayon::count();

        $this->from('/register/admin')->post('/register/admin', $this->payload())
            ->assertRedirect('/register/admin')
            ->assertSessionHasErrors(['rayon_name' => 'Rayon ini sudah memiliki Admin. Silakan gunakan rayon lain.']);

        $this->assertDatabaseMissing('users', ['email' => 'adminbaru@example.test']);
        $this->assertSame($rayonCountBefore, Rayon::count());
        $this->assertSame($existingAdmin->id, User::query()->where('role', 'admin')->where('rayon_id', $rayon->id)->value('id'));
    }

    public function test_rayon_name_variants_attach_to_existing_rayon_without_duplicating_it(): void
    {
        $existing = $this->makeRayon('rayon-baru-uji', 'Rayon Baru Uji');
        $rayonCountBefore = Rayon::count();

        // A casing/spacing variant resolves to the existing rayon instead of duplicating it.
        $this->post('/register/admin', $this->payload(['rayon_name' => '  RAYON   baru   UJI  ']))
            ->assertRedirect(route('login'));

        $this->assertSame($rayonCountBefore, Rayon::count());
        $this->assertSame(1, Rayon::query()->where('name', 'Rayon Baru Uji')->count());

        $admin = User::query()->where('email', 'adminbaru@example.test')->firstOrFail();
        $this->assertSame($existing->id, $admin->rayon_id);

        // Now that the rayon has an admin, further variants are rejected.
        foreach (['rayon baru uji', 'RAYON BARU UJI'] as $variant) {
            $this->from('/register/admin')->post('/register/admin', $this->payload([
                'rayon_name' => $variant,
                'username' => 'adminlain',
                'email' => 'adminlain@example.test',
            ]))
                ->assertRedirect('/register/admin')
                ->assertSessionHasErrors('rayon_name');
        }

        $this->assertSame($rayonCountBefore, Rayon::count());
        $this->assertDatabaseMissing('users', ['email' => 'adminlain@example.test']);
    }

    public function test_failed_admin_registration_leaves_no_rayon_or_admin_behind(): void
    {
        $rayonCountBefore = Rayon::count();
        User::factory()->create([
            'username' => 'adminbaru',
            'email' => 'adminbaru@example.test',
            'role' => 'student',
        ]);

        // Duplicate username/email: everything must roll back, including the new rayon.
        $this->from('/register/admin')->post('/register/admin', $this->payload())
            ->assertRedirect('/register/admin')
            ->assertSessionHasErrors(['username', 'email']);

        $this->assertSame($rayonCountBefore, Rayon::count());
        $this->assertDatabaseMissing('rayons', ['name' => 'Rayon Baru Uji']);
        $this->assertSame(1, User::query()->where('email', 'adminbaru@example.test')->count());
    }

    public function test_duplicate_username_and_email_are_rejected_for_admin_registration(): void
    {
        User::factory()->create([
            'username' => 'adminbaru',
            'email' => 'adminbaru@example.test',
            'role' => 'student',
        ]);

        $this->from('/register/admin')->post('/register/admin', $this->payload())
            ->assertRedirect('/register/admin')
            ->assertSessionHasErrors(['username', 'email']);

        $this->assertDatabaseMissing('users', ['role' => 'admin']);
        $this->assertDatabaseMissing('rayons', ['name' => 'Rayon Baru Uji']);
    }

    public function test_manipulated_request_cannot_choose_role_or_existing_rayon(): void
    {
        $existing = $this->makeRayon('rayon-ada', 'Rayon Sudah Ada');

        $this->post('/register/admin', $this->payload([
            'role' => 'student',
            'rayon_id' => $existing->id,
            'siswa_id' => 999999,
        ]))->assertRedirect(route('login'));

        $admin = User::query()->where('email', 'adminbaru@example.test')->firstOrFail();
        $rayon = Rayon::query()->where('name', 'Rayon Baru Uji')->firstOrFail();

        $this->assertSame('admin', $admin->role);
        $this->assertSame($rayon->id, $admin->rayon_id);
        $this->assertNotSame($existing->id, $admin->rayon_id);
        $this->assertNull($admin->siswa_id);
    }

    public function test_two_registrations_with_same_rayon_name_do_not_duplicate_rayon_or_admin(): void
    {
        $this->post('/register/admin', $this->payload())->assertRedirect(route('login'));

        $this->from('/register/admin')->post('/register/admin', $this->payload([
            'name' => 'Admin Kedua',
            'username' => 'adminkedua',
            'email' => 'adminkedua@example.test',
            'rayon_name' => 'rayon baru uji',
        ]))->assertRedirect('/register/admin')
            ->assertSessionHasErrors(['rayon_name' => 'Rayon ini sudah memiliki Admin. Silakan gunakan rayon lain.']);

        $this->assertSame(1, Rayon::query()->where('name', 'Rayon Baru Uji')->count());
        $this->assertSame(1, User::query()->where('role', 'admin')->count());
        $this->assertDatabaseMissing('users', ['email' => 'adminkedua@example.test']);

        // The database unique constraint on the normalized name also rejects a direct duplicate.
        $this->expectException(QueryException::class);
        Rayon::create(['name' => 'RAYON BARU UJI', 'code' => 'rayon-duplikat-langsung', 'is_active' => true]);
    }

    public function test_new_admin_only_accesses_own_rayon(): void
    {
        $otherRayon = $this->makeRayon('rayon-lain', 'Rayon Lain');
        [$ownStudent] = $this->makeStudentUser(
            Rayon::query()->where('name', 'Rayon Baru Uji')->first()
                ?? $this->makeRayon('rayon-baru-uji', 'Rayon Baru Uji')
        );
        $otherStudent = Student::create([
            'rayon_id' => $otherRayon->id,
            'nis' => '888002',
            'full_name' => 'Siswa Rayon Lain',
            'class_level' => 'XI',
            'rombel' => 'DKV XI-1',
            'major' => 'DKV',
        ]);

        $this->post('/register/admin', $this->payload([
            'rayon_name' => 'Rayon Admin Mandiri',
        ]))->assertRedirect(route('login'));

        $admin = User::query()->where('email', 'adminbaru@example.test')->firstOrFail();
        $ownRayon = $admin->rayon;

        $ownStudent->update(['rayon_id' => $ownRayon->id]);
        $adminStudent = Student::create([
            'rayon_id' => $ownRayon->id,
            'nis' => '888003',
            'full_name' => 'Siswa Rayon Sendiri',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);

        $this->actingAs($admin)->get('/students')
            ->assertOk()
            ->assertSee('Siswa Rayon Sendiri')
            ->assertDontSee('Siswa Rayon Lain');

        $this->actingAs($admin)->get("/users/rayon/{$ownRayon->id}")->assertNotFound();
        $this->actingAs($admin)->get("/users/rayon/{$otherRayon->id}")->assertNotFound();
        $this->actingAs($admin)->get("/students/{$otherStudent->id}")->assertNotFound();
        $this->actingAs($admin)->get("/students/{$adminStudent->id}")->assertOk();
        $this->actingAs($admin)->get('/dashboard')->assertDontSee('Kelola Akun');
    }

    public function test_admin_registration_does_not_change_student_registration_or_existing_student(): void
    {
        $rayon = $this->makeRayon('rayon-ada', 'Rayon Sudah Ada');
        [$student, $studentUser] = $this->makeStudentUser($rayon);

        $this->post('/register/admin', $this->payload())->assertRedirect(route('login'));

        $this->assertSame('student', $studentUser->fresh()->role);
        $this->assertSame($rayon->id, $studentUser->fresh()->rayon_id);
        $this->assertSame($studentUser->id, $student->fresh()->user_id);

        $otherStudent = Student::create([
            'rayon_id' => $rayon->id,
            'nis' => '777002',
            'full_name' => 'Siswa Pendaftar Mandiri',
            'class_level' => 'X',
            'rombel' => 'PPLG X-1',
            'major' => 'PPLG',
        ]);

        $this->post('/register', [
            'nis' => '777002',
            'username' => 'siswa.mandiri',
            'email' => 'siswa.mandiri@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('login'));

        $registered = User::query()->where('nis', '777002')->firstOrFail();
        $this->assertSame('student', $registered->role);
        $this->assertSame($otherStudent->id, $registered->siswa_id);
        $this->assertSame($rayon->id, $registered->rayon_id);
    }

    public function test_kelola_akun_stays_removed_after_admin_registration_change(): void
    {
        $this->post('/register/admin', $this->payload())->assertRedirect(route('login'));
        $admin = User::query()->where('email', 'adminbaru@example.test')->firstOrFail();

        $this->actingAs($admin)->get('/users')->assertNotFound();
        $this->actingAs($admin)->get("/users/rayon/{$admin->rayon_id}")->assertNotFound();
        $this->actingAs($admin)->post('/users', [])->assertNotFound();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertDontSee('Kelola Akun');
    }
}
