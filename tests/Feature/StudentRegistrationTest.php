<?php

namespace Tests\Feature;

use App\Models\Rayon;
use App\Models\RayonGroup;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function makeRayon(string $code, ?RayonGroup $group = null): Rayon
    {
        return Rayon::create([
            'name' => 'Rayon '.ucwords(str_replace('-', ' ', $code)),
            'code' => $code,
            'is_active' => true,
            'rayon_group_id' => $group?->id,
        ]);
    }

    private function makeStudent(Rayon $rayon, string $nis = '123456', string $name = 'Siswa Terdaftar'): Student
    {
        return Student::create([
            'rayon_id' => $rayon->id,
            'nis' => $nis,
            'full_name' => $name,
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
        ]);
    }

    private function makeAdmin(Rayon $rayon): User
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'rayon_id' => $rayon->id,
            'account_status' => 'Aktif',
            'must_change_password' => false,
        ]);
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }

    private function payload(Student $student, array $overrides = []): array
    {
        return array_merge([
            'nis' => $student->nis,
            'username' => 'siswa.baru',
            'email' => 'siswa.baru@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }

    public function test_guest_can_open_registration_page_and_login_has_buat_akun_link(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Daftar sebagai Siswa')
            ->assertSee('Daftar sebagai Admin')
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('href="'.route('register.admin').'"', false);

        $this->get('/register')
            ->assertOk()
            ->assertSee('Buat Akun Siswa')
            ->assertSee('NIS')
            ->assertSee('Konfirmasi Password')
            ->assertSee('href="'.route('login').'"', false);
    }

    public function test_registration_with_registered_nis_creates_student_account_linked_to_student_and_rayon(): void
    {
        $rayon = $this->makeRayon('reg-rayon-a');
        $student = $this->makeStudent($rayon);
        $studentCount = Student::count();

        $this->post('/register', $this->payload($student))
            ->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $this->assertSame($studentCount, Student::count());

        $user = User::query()->where('nis', $student->nis)->firstOrFail();

        $this->assertSame('student', $user->role);
        $this->assertSame($student->full_name, $user->name);
        $this->assertSame($student->id, $user->siswa_id);
        $this->assertSame($user->id, $student->fresh()->user_id);
        $this->assertSame($rayon->id, $user->rayon_id);
        $this->assertSame('Aktif', $user->account_status ?? 'Aktif');
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertNotSame('password123', $user->password);

        // The new account can immediately login with its username.
        $this->post('/login', [
            'login' => 'siswa.baru',
            'password' => 'password123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_unregistered_nis_is_rejected(): void
    {
        $this->makeRayon('reg-rayon-a');

        $this->from('/register')->post('/register', [
            'nis' => '000000',
            'username' => 'tidak.terdaftar',
            'email' => 'tidak.terdaftar@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/register')->assertSessionHasErrors('nis');

        $this->assertDatabaseMissing('users', ['nis' => '000000']);
        $this->assertDatabaseMissing('students', ['nis' => '000000']);
    }

    public function test_nis_that_already_has_account_is_rejected(): void
    {
        $rayon = $this->makeRayon('reg-rayon-a');
        $student = $this->makeStudent($rayon);

        $this->post('/register', $this->payload($student))->assertRedirect(route('login'));

        $this->from('/register')->post('/register', $this->payload($student, [
            'username' => 'siswa.kedua',
            'email' => 'siswa.kedua@example.test',
        ]))->assertRedirect('/register')->assertSessionHasErrors('nis');

        $this->assertSame(1, User::query()->where('nis', $student->nis)->count());
    }

    public function test_duplicate_username_and_email_are_rejected(): void
    {
        $rayon = $this->makeRayon('reg-rayon-a');
        $student = $this->makeStudent($rayon);
        User::factory()->create([
            'username' => 'siswa.baru',
            'email' => 'siswa.baru@example.test',
            'role' => 'student',
            'rayon_id' => $rayon->id,
        ]);

        $this->from('/register')->post('/register', $this->payload($student))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['username', 'email']);

        $this->assertSame(0, User::query()->where('nis', $student->nis)->count());
        $this->assertNull($student->fresh()->user_id);
    }

    public function test_guest_cannot_register_as_admin_or_manipulate_role_and_rayon(): void
    {
        $rayonA = $this->makeRayon('reg-rayon-a');
        $rayonB = $this->makeRayon('reg-rayon-b');
        $student = $this->makeStudent($rayonA);

        foreach ([
            ['role' => 'admin'],
            ['rayon_id' => $rayonB->id],
            ['siswa_id' => $student->id],
            ['role' => 'admin', 'rayon_id' => $rayonB->id],
        ] as $manipulation) {
            $this->from('/register')
                ->post('/register', $this->payload($student, $manipulation))
                ->assertRedirect('/register')
                ->assertSessionHasErrors();

            $this->assertDatabaseMissing('users', ['role' => 'admin']);
            $this->assertDatabaseMissing('users', ['nis' => $student->nis]);
        }

        $this->assertNull($student->fresh()->user_id);
    }

    public function test_registered_student_only_sees_own_rayon_data(): void
    {
        $rayonA = $this->makeRayon('reg-rayon-a');
        $rayonB = $this->makeRayon('reg-rayon-b');
        $studentA = $this->makeStudent($rayonA, '111111', 'Siswa Rayon A Registrasi');
        $studentB = $this->makeStudent($rayonB, '222222', 'Siswa Rayon B Rahasia');

        $this->post('/register', $this->payload($studentA))->assertRedirect(route('login'));

        $user = User::query()->where('nis', $studentA->nis)->firstOrFail();

        $this->actingAs($user)->get('/students')
            ->assertOk()
            ->assertSee('Siswa Rayon A Registrasi')
            ->assertDontSee('Siswa Rayon B Rahasia');

        $this->actingAs($user)->get("/students/{$studentB->id}")->assertNotFound();
        $this->actingAs($user)->get('/users')->assertNotFound();
    }

    public function test_kelola_akun_is_gone_and_admin_manages_students_via_data_siswa(): void
    {
        $group = RayonGroup::create(['name' => 'Kelompok Uji']);
        $rayonA = $this->makeRayon('reg-rayon-a', $group);
        $rayonB = $this->makeRayon('reg-rayon-b');
        $adminA = $this->makeAdmin($rayonA);
        $studentA = $this->makeStudent($rayonA, '111111', 'Siswa A Data Siswa');
        $studentB = $this->makeStudent($rayonB, '222222', 'Siswa B Data Siswa');

        $this->post('/register', $this->payload($studentA))->assertRedirect(route('login'));
        $this->post('/register', $this->payload($studentB, [
            'username' => 'siswa.b',
            'email' => 'siswa.b@example.test',
        ]))->assertRedirect(route('login'));

        // Kelola Akun routes are removed and its menu entry is gone.
        $this->actingAs($adminA)->get('/users')->assertNotFound();
        $this->actingAs($adminA)->get("/users/rayon/{$rayonA->id}")->assertNotFound();
        $this->actingAs($adminA)->get("/users/kelompok/{$group->id}")->assertNotFound();
        $this->actingAs($adminA)->post('/users', [])->assertNotFound();
        $this->actingAs($adminA)->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Kelola Akun');

        // Data Siswa remains the place where the admin manages student identity data.
        $this->actingAs($adminA)->get('/students')
            ->assertOk()
            ->assertSee('Siswa A Data Siswa')
            ->assertDontSee('Siswa B Data Siswa');
    }

    public function test_registration_without_username_defaults_to_nis(): void
    {
        $rayon = $this->makeRayon('reg-rayon-a');
        $student = $this->makeStudent($rayon, '654321');

        $this->post('/register', [
            'nis' => '654321',
            'email' => 'hanya.email@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('login'));

        $user = User::query()->where('nis', '654321')->firstOrFail();

        $this->assertSame('654321', $user->username);
        $this->assertSame('hanya.email@example.test', $user->email);
    }

    public function test_registration_with_only_username_generates_email_and_requires_username_or_email(): void
    {
        $rayon = $this->makeRayon('reg-rayon-a');
        $student = $this->makeStudent($rayon, '654322');

        $this->from('/register')->post('/register', [
            'nis' => '654322',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/register')->assertSessionHasErrors('username');

        $this->post('/register', [
            'nis' => '654322',
            'username' => 'hanya.username',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('login'));

        $user = User::query()->where('nis', '654322')->firstOrFail();

        $this->assertSame('hanya.username', $user->username);
        $this->assertSame('654322@siswa.rayon.local', $user->email);
    }
}
