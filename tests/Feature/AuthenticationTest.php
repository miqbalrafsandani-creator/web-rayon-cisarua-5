<?php

namespace Tests\Feature;

use App\Models\Rayon;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function defaultRayonId(): int
    {
        return Rayon::query()->where('code', 'cisarua-5')->value('id');
    }

    public function test_highlight_button_demo_route_is_removed(): void
    {
        $this->get('/ui/highlight-button')->assertNotFound();
    }

    public function test_guest_can_view_login_page(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Selamat Datang')
            ->assertDontSee('Masuk sebagai')
            ->assertDontSee('data-role-btn', false);
    }

    public function test_admin_can_login_with_email_and_access_crud(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.test',
            'role' => 'admin',
            'rayon_id' => $this->defaultRayonId(),
            'password' => Hash::make('password-admin'),
        ]);

        $this->post('/login', [
            'login' => 'admin@example.test',
            'password' => 'password-admin',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($admin);
        $this->get('/students/create')->assertOk();
    }

    public function test_student_can_login_with_nis_but_cannot_access_admin_crud(): void
    {
        $studentUser = User::factory()->create([
            'nis' => '12345',
            'role' => 'student',
            'rayon_id' => $this->defaultRayonId(),
            'password' => Hash::make('password-siswa'),
        ]);

        $student = Student::create([
            'rayon_id' => $this->defaultRayonId(),
            'user_id' => $studentUser->id,
            'nis' => '12345',
            'full_name' => 'Siswa Uji',
            'class_level' => 'XI',
            'rombel' => 'PPLG 1',
            'major' => 'PPLG',
        ]);

        $this->post('/login', [
            'login' => '12345',
            'password' => 'password-siswa',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($studentUser);
        $this->get('/students')->assertOk()->assertSee('Siswa Uji');
        $this->get('/students/create')->assertForbidden();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        User::factory()->create(['email' => 'admin@example.test']);

        $this->from('/login')->post('/login', [
            'login' => 'admin@example.test',
            'password' => 'wrong-password',
        ])->assertRedirect('/login')->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_student_can_change_password_and_login_with_nis(): void
    {
        $studentUser = User::factory()->create([
            'nis' => '556677',
            'role' => 'student',
            'password' => Hash::make('password123'),
        ]);

        Student::create([
            'user_id' => $studentUser->id,
            'nis' => '556677',
            'full_name' => 'Siswa Baru',
            'class_level' => 'X',
            'rombel' => 'PPLG X-1',
            'major' => 'PPLG',
            'phone' => '081299998888',
        ]);

        $this->actingAs($studentUser)->put('/password', [
            'current_password' => 'password123',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertSessionHasNoErrors();

        $this->post('/logout')->assertRedirect('/');

        $this->post('/login', [
            'login' => '556677',
            'password' => 'newpassword123',
        ])->assertRedirect('/dashboard');
    }

    public function test_public_registration_requires_registered_nis(): void
    {
        $this->from('/register')->post('/register', [
            'nis' => '998877',
            'email' => 'rombel.salah@example.test',
            'username' => 'rombel.salah',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/register')->assertSessionHasErrors('nis');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['nis' => '998877']);
        $this->assertDatabaseMissing('students', ['nis' => '998877']);
    }

    public function test_student_with_temporary_password_is_forced_to_change_it_and_disabled_account_cannot_login(): void
    {
        $studentUser = User::factory()->create([
            'nis' => '778899',
            'role' => 'student',
            'password' => Hash::make('sementara123'),
            'must_change_password' => true,
        ]);

        $this->post('/login', [
            'login' => '778899',
            'password' => 'sementara123',
        ])->assertRedirect('/password');

        $this->actingAs($studentUser)->get('/dashboard')->assertRedirect('/password');

        $this->actingAs($studentUser)->put('/password', [
            'current_password' => 'sementara123',
            'password' => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ])->assertSessionHasNoErrors();

        $this->assertFalse((bool) $studentUser->fresh()->must_change_password);

        $studentUser->update(['account_status' => 'Dinonaktifkan']);
        $this->post('/logout')->assertRedirect('/');

        $this->from('/login')->post('/login', [
            'login' => '778899',
            'password' => 'passwordbaru123',
        ])->assertRedirect('/login')->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_guest_can_view_landing_page(): void
    {
        $this->get('/tentang')
            ->assertOk()
            ->assertSee('RAYONKU')
            ->assertSee('Satu Platform, Semua Informasi Rayon')
            ->assertSee('Login');
    }

    public function test_authenticated_user_sees_dashboard_link_on_landing_page(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'rayon_id' => $this->defaultRayonId(),
        ]);

        $this->actingAs($admin)->get('/tentang')
            ->assertOk()
            ->assertSee('Buka Dashboard');
    }

    public function test_admin_has_no_account_menu_or_rayon_menu_and_legacy_central_admin_is_rejected(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'rayon_id' => $this->defaultRayonId(),
        ]);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Kelola Akun')
            ->assertDontSee('Kelola Rayon')
            ->assertSee('Data Siswa');

        $legacyCentralAdmin = User::factory()->create([
            'role' => 'central_admin',
            'rayon_id' => null,
        ]);

        $this->assertFalse($legacyCentralAdmin->hasKnownRole());
        $this->assertFalse($legacyCentralAdmin->isAdmin());

        $this->actingAs($legacyCentralAdmin)->get('/dashboard')
            ->assertForbidden();
    }

    public function test_root_shows_landing_page_for_guests_and_dashboard_button_when_authenticated(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('RAYONKU')
            ->assertSee('Login ke RAYONKU')
            ->assertSee('href="'.route('login').'"', false)
            ->assertDontSee('Buka Dashboard');

        $admin = User::factory()->create([
            'role' => 'admin',
            'rayon_id' => $this->defaultRayonId(),
        ]);

        $this->actingAs($admin)->get('/')
            ->assertOk()
            ->assertSee('Buka Dashboard')
            ->assertSee('href="'.route('dashboard').'"', false);

        $this->post('/logout')->assertRedirect('/');

        $this->get('/dashboard')->assertRedirect('/login');
    }
}
