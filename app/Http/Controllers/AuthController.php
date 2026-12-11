<?php

namespace App\Http\Controllers;

use App\Models\Rayon;
use App\Models\RayonGroup;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function createRegister(): View
    {
        return view('auth.register');
    }

    public function storeRegister(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nis' => ['required', 'string', 'max:50'],
            'username' => ['nullable', 'string', 'max:255', Rule::unique('users', 'username')],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['prohibited'],
            'rayon_id' => ['prohibited'],
            'siswa_id' => ['prohibited'],
            'student_id' => ['prohibited'],
        ], [
            'nis.required' => 'NIS wajib diisi.',
            'nis.max' => 'NIS terlalu panjang.',
            'username.unique' => 'Username sudah digunakan. Silakan pilih username lain.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah digunakan. Silakan pilih email lain.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal harus berisi 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok dengan password.',
            'role.prohibited' => 'Role tidak dapat ditentukan oleh pendaftar.',
            'rayon_id.prohibited' => 'Rayon ditentukan otomatis berdasarkan NIS.',
            'siswa_id.prohibited' => 'Data siswa ditentukan otomatis berdasarkan NIS.',
            'student_id.prohibited' => 'Data siswa ditentukan otomatis berdasarkan NIS.',
        ]);

        $nis = trim($data['nis']);
        $username = isset($data['username']) ? trim((string) $data['username']) : '';
        $email = isset($data['email']) ? strtolower(trim((string) $data['email'])) : '';

        if ($username === '' && $email === '') {
            throw ValidationException::withMessages([
                'username' => 'Username atau email wajib diisi.',
            ]);
        }

        $username = $username !== '' ? $username : $nis;
        $email = $email !== '' ? $email : $nis.'@siswa.rayon.local';

        try {
            DB::transaction(function () use ($nis, $username, $email, $data): void {
                $student = Student::query()
                    ->where('nis', $nis)
                    ->lockForUpdate()
                    ->first();

                if ($student === null) {
                    throw ValidationException::withMessages([
                        'nis' => 'NIS tidak terdaftar. Pastikan NIS sesuai dengan data siswa yang dimasukkan admin rayon Anda.',
                    ]);
                }

                $alreadyHasAccount = $student->user_id !== null
                    || User::query()->where('siswa_id', $student->id)->exists()
                    || User::query()->where('nis', $student->nis)->exists();

                if ($alreadyHasAccount) {
                    throw ValidationException::withMessages([
                        'nis' => 'NIS ini sudah memiliki akun. Silakan login atau hubungi admin rayon Anda.',
                    ]);
                }

                if (User::query()->where('username', $username)->exists()) {
                    throw ValidationException::withMessages([
                        'username' => 'Username sudah digunakan. Silakan pilih username lain.',
                    ]);
                }

                if (User::query()->where('email', $email)->exists()) {
                    throw ValidationException::withMessages([
                        'email' => 'Email sudah digunakan. Silakan pilih email lain.',
                    ]);
                }

                $user = new User([
                    'name' => $student->full_name,
                    'email' => $email,
                    'username' => $username,
                    'nis' => $student->nis,
                    'password' => Hash::make($data['password']),
                    'rayon_id' => $student->rayon_id,
                    'siswa_id' => $student->id,
                    'account_status' => 'Aktif',
                    'must_change_password' => false,
                ]);
                $user->forceFill(['role' => 'student'])->save();

                $student->update(['user_id' => $user->id]);
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'nis' => 'NIS ini sudah memiliki akun atau username/email sudah digunakan. Silakan coba lagi atau hubungi admin rayon Anda.',
            ]);
        }

        return to_route('login')->with('success', 'Akun siswa berhasil dibuat. Silakan login menggunakan akun baru Anda.');
    }

    public function createAdminRegister(): View
    {
        $rayonGroups = RayonGroup::query()
            ->orderByRaw('LENGTH(name) ASC, name ASC')
            ->get();

        return view('auth.register-admin', compact('rayonGroups'));
    }

    public function storeAdminRegister(Request $request): RedirectResponse
    {
        $request->merge([
            'rayon_name' => $request->input('rayon_name') ?? $request->input('nama_rayon') ?? $request->input('rayon'),
            'rayon_group_id' => $request->input('rayon_group_id') ?? $request->input('kelompok_rayon_id') ?? $request->input('rayon_group') ?? $request->input('kelompok_rayon'),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', Rule::unique('users', 'username')],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'rayon_name' => ['required', 'string', 'max:255'],
            'rayon_group_id' => ['nullable', 'integer', Rule::exists('rayon_groups', 'id')],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.max' => 'Nama lengkap terlalu panjang.',
            'username.required' => 'Username wajib diisi.',
            'username.unique' => 'Username sudah digunakan. Silakan pilih username lain.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah digunakan. Silakan pilih email lain.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal harus berisi 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok dengan password.',
            'rayon_name.required' => 'Nama rayon wajib diisi.',
            'rayon_name.max' => 'Nama rayon terlalu panjang.',
            'rayon_group_id.exists' => 'Kelompok rayon yang dipilih tidak tersedia.',
        ]);

        $name = trim($data['name']);
        $username = trim((string) $data['username']);
        $email = strtolower(trim((string) $data['email']));
        $rayonName = $this->normalizeRayonDisplayName((string) $data['rayon_name']);
        $rayonGroupId = isset($data['rayon_group_id']) ? (int) $data['rayon_group_id'] : null;

        try {
            DB::transaction(function () use ($name, $username, $email, $rayonName, $rayonGroupId, $data): void {
                $rayon = $this->findRayonByNormalizedName($rayonName, lock: true);

                if ($rayon !== null && $this->rayonHasActiveAdmin($rayon->id)) {
                    throw ValidationException::withMessages([
                        'rayon_name' => 'Rayon ini sudah memiliki Admin. Silakan gunakan rayon lain.',
                    ]);
                }

                if (User::query()->where('username', $username)->exists()) {
                    throw ValidationException::withMessages([
                        'username' => 'Username sudah digunakan. Silakan pilih username lain.',
                    ]);
                }

                if (User::query()->where('email', $email)->exists()) {
                    throw ValidationException::withMessages([
                        'email' => 'Email sudah digunakan. Silakan pilih email lain.',
                    ]);
                }

                $rayon ??= Rayon::create([
                    'name' => $rayonName,
                    'code' => $this->uniqueRayonCode($rayonName),
                    'description' => null,
                    'is_active' => true,
                    'rayon_group_id' => $rayonGroupId,
                ]);

                $user = new User([
                    'name' => $name,
                    'email' => $email,
                    'username' => $username,
                    'nis' => null,
                    'password' => Hash::make($data['password']),
                    'rayon_id' => $rayon->id,
                    'siswa_id' => null,
                    'account_status' => 'Aktif',
                    'must_change_password' => false,
                ]);
                $user->forceFill(['role' => 'admin'])->save();
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages($this->adminRegisterUniqueMessages($exception, $rayonName, $username, $email));
        }

        return to_route('login')->with('success', 'Akun admin berhasil dibuat. Silakan login menggunakan akun baru Anda.');
    }

    private function findRayonByNormalizedName(string $name, bool $lock = false): ?Rayon
    {
        $normalized = $this->normalizeRayonName($name);

        $query = Rayon::query();

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get()->first(
            fn (Rayon $rayon): bool => $this->normalizeRayonName($rayon->name) === $normalized
        );
    }

    private function rayonHasActiveAdmin(int $rayonId): bool
    {
        return User::query()
            ->where('role', 'admin')
            ->where('rayon_id', $rayonId)
            ->where(function ($query): void {
                $query->where('account_status', 'Aktif')
                    ->orWhereNull('account_status');
            })
            ->lockForUpdate()
            ->exists();
    }

    private function normalizeRayonDisplayName(string $name): string
    {
        return preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);
    }

    private function normalizeRayonName(string $name): string
    {
        return mb_strtolower($this->normalizeRayonDisplayName($name));
    }

    private function rayonNameIsTaken(string $name): bool
    {
        $normalized = $this->normalizeRayonName($name);

        return Rayon::query()
            ->get(['name'])
            ->contains(fn (Rayon $rayon): bool => $this->normalizeRayonName($rayon->name) === $normalized);
    }

    private function uniqueRayonCode(string $rayonName): string
    {
        $base = Str::slug($rayonName);
        $base = $base !== '' ? $base : 'rayon-baru';

        $code = $base;
        $suffix = 2;

        while (Rayon::query()->where('code', $code)->exists()) {
            $code = $base.'-'.$suffix;
            $suffix++;
        }

        return $code;
    }

    private function adminRegisterUniqueMessages(QueryException $exception, string $rayonName, string $username, string $email): array
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'rayon_name_normalized') || str_contains($message, 'one_active_admin') || $this->rayonNameIsTaken($rayonName)) {
            return ['rayon_name' => 'Rayon ini sudah memiliki Admin. Silakan gunakan rayon lain.'];
        }

        if (User::query()->where('username', $username)->exists()) {
            return ['username' => 'Username sudah digunakan. Silakan pilih username lain.'];
        }

        if (User::query()->where('email', $email)->exists()) {
            return ['email' => 'Email sudah digunakan. Silakan pilih email lain.'];
        }

        return ['rayon_name' => 'Rayon ini sudah memiliki Admin. Silakan gunakan rayon lain.'];
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'UNIQUE constraint failed')
            || str_contains($message, 'Duplicate entry')
            || (string) ($exception->errorInfo[0] ?? '') === '23000';
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $fields = filter_var($credentials['login'], FILTER_VALIDATE_EMAIL)
            ? ['email', 'username']
            : ['username', 'nis'];

        $authenticated = false;

        foreach ($fields as $field) {
            if (Auth::attempt([$field => $credentials['login'], 'password' => $credentials['password']])) {
                $authenticated = true;
                break;
            }
        }

        if (! $authenticated) {
            return back()
                ->withErrors(['login' => 'Username atau password tidak valid.'])
                ->onlyInput('login');
        }

        if (! $request->user()->isAccountActive()) {
            Auth::logout();

            return back()
                ->withErrors(['login' => 'Akun Anda telah dinonaktifkan. Hubungi admin rayon.'])
                ->onlyInput('login');
        }

        $request->session()->regenerate();

        if ($request->user()->must_change_password) {
            return to_route('password.edit');
        }

        return to_route('dashboard');
    }

    public function editPassword(): View
    {
        return view('auth.password');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ]);

        return back()->with('success', 'Password berhasil diperbarui.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }
}
