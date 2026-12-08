<?php

namespace App\Http\Controllers;

use App\Models\Rayon;
use App\Models\RayonGroup;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', User::class), 403);

        // Halaman utama menampilkan kelompok rayon beserta rayon
        // anaknya; daftar akun dibuka per rayon melalui rayon().
        // Operator global melihat semua kelompok, admin rayon hanya
        // kelompok yang memuat rayon miliknya (dan rayon itu sendiri
        // bila belum masuk kelompok mana pun).
        $groups = RayonGroup::query()
            ->whereHas('rayons', function ($query) use ($request) {
                $query->where('is_active', true)
                    ->when($request->user()->isRayonAdmin(), fn ($query) => $query->whereKey($request->user()->rayon_id));
            })
            ->with(['rayons' => function ($query) {
                $query->where('is_active', true)->orderByRaw('LENGTH(name) ASC, name ASC');
            }])
            ->orderByRaw('LENGTH(name) ASC, name ASC')
            ->get();

        $ungroupedRayons = $this->withStudentAccountCounts(
            Rayon::query()
                ->where('is_active', true)
                ->whereNull('rayon_group_id')
                ->when($request->user()->isRayonAdmin(), fn ($query) => $query->whereKey($request->user()->rayon_id)),
        )->orderByRaw('LENGTH(name) ASC, name ASC')->get();

        $operatorUsers = $request->user()->isSuperAdmin()
            ? User::query()->whereIn('role', ['super_admin', 'central_admin'])->latest()->get()
            : collect();

        $orphanUsers = $request->user()->isSuperAdmin()
            ? User::query()
                ->where('role', 'student')
                ->whereNull('rayon_id')
                ->whereNull('siswa_id')
                ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('students')->whereColumn('students.user_id', 'users.id'))
                ->latest()
                ->get()
            : collect();
        $activeRayons = $request->user()->isSuperAdmin()
            ? Rayon::query()->where('is_active', true)->orderByRaw('LENGTH(name) ASC, name ASC')->get()
            : collect();

        return view('users.index', compact('groups', 'ungroupedRayons', 'operatorUsers', 'orphanUsers', 'activeRayons'));
    }

    public function group(Request $request, RayonGroup $rayonGroup): View
    {
        abort_unless($request->user()->can('viewGroup', $rayonGroup), 404);

        $rayons = $this->withStudentAccountCounts(
            $rayonGroup->rayons()
                ->where('is_active', true)
                ->when($request->user()->isRayonAdmin(), fn ($query) => $query->whereKey($request->user()->rayon_id)),
        )->orderByRaw('LENGTH(name) ASC, name ASC')->get();

        return view('users.group', compact('rayonGroup', 'rayons'));
    }

    /**
     * Tambahkan hitungan akun siswa per rayon ke query rayon mana pun.
     */
    private function withStudentAccountCounts(mixed $query): mixed
    {
        return $query->withCount([
            'users as student_accounts_count' => fn ($query) => $query->where('role', 'student'),
            'users as active_student_accounts_count' => fn ($query) => $query->where('role', 'student')
                ->where(fn ($query) => $query->where('account_status', 'Aktif')->orWhereNull('account_status')),
            'users as inactive_student_accounts_count' => fn ($query) => $query->where('role', 'student')
                ->whereNotNull('account_status')
                ->where('account_status', '!=', 'Aktif'),
            'students as students_without_account_count' => fn ($query) => $query
                ->whereNull('user_id')
                ->whereDoesntHave('account'),
        ]);
    }

    public function rayon(Request $request, Rayon $rayon): View
    {
        abort_unless($request->user()->can('viewRayon', $rayon), 404);

        $users = User::query()
            ->forRayon($rayon->id)
            ->with('rayon')
            ->when($request->user()->isCentralAdmin(), fn ($query) => $query->whereIn('role', ['admin', 'student']))
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q')->toString();
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('users.rayon', compact('rayon', 'users'));
    }

    /**
     * Autocomplete pencarian siswa untuk form Tambah Akun Pengguna.
     * Admin rayon hanya mencari pada rayonnya; operator global pada
     * semua rayon, atau pada rayon tertentu bila rayon_id diberikan.
     * Hasil dibatasi dan tidak membawa data sensitif.
     */
    public function studentSearch(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('viewAny', User::class), 403);

        $keyword = trim((string) $request->query('q', ''));
        $rayonId = $request->query('rayon_id');

        if ($request->user()->isRayonAdmin() && $rayonId !== null && (int) $rayonId !== (int) $request->user()->rayon_id) {
            return response()->json([]);
        }

        $students = Student::query()
            ->with(['rayon', 'user', 'account'])
            ->when($rayonId !== null, fn ($query) => $query->where('rayon_id', (int) $rayonId))
            ->when($request->user()->isRayonAdmin(), fn ($query) => $query->where('rayon_id', $request->user()->rayon_id))
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($query) use ($keyword) {
                    $query->where('full_name', 'like', "%{$keyword}%")
                        ->orWhere('nis', 'like', "%{$keyword}%");
                });
            })
            ->orderBy('full_name')
            ->limit(8)
            ->get(['id', 'rayon_id', 'user_id', 'nis', 'full_name', 'class_level', 'major', 'rombel']);

        return response()->json($students->map(fn (Student $student) => [
            'id' => $student->id,
            'full_name' => $student->full_name,
            'nis' => $student->nis,
            'class_level' => $student->class_level,
            'major' => $student->major,
            'rombel' => $student->rombel,
            'rayon_id' => $student->rayon_id,
            'rayon_name' => $student->rayon?->name,
            'has_account' => $student->user_id !== null || $student->account !== null,
        ])->values());
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->input('role') === 'student') {
            return $this->storeStudentAccount($request);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'username' => ['nullable', 'string', 'max:255', Rule::unique('users', 'username')],
            'nis' => ['nullable', 'string', 'max:50', Rule::unique('users', 'nis')],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['super_admin', 'central_admin', 'admin'])],
            'rayon_id' => $request->input('role') === 'admin'
                ? ['required', 'integer', Rule::exists('rayons', 'id')->where('is_active', true)]
                : ['prohibited'],
        ]);

        $ability = match ($data['role']) {
            'super_admin' => 'createSuperAdmin',
            'central_admin' => 'createCentralAdmin',
            default => 'createRayonAdmin',
        };

        abort_unless($request->user()->can($ability, User::class), 403);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'username' => $data['username'] ?? null,
            'nis' => $data['nis'] ?? null,
            'password' => Hash::make($data['password']),
            'rayon_id' => $data['role'] === 'admin' ? $data['rayon_id'] : null,
            'account_status' => 'Aktif',
            'must_change_password' => true,
        ]);
        $user->forceFill(['role' => $data['role']])->save();

        return to_route('users.index')->with('success', 'Akun pengguna berhasil dibuat.');
    }

    /**
     * Buat akun login untuk Student yang sudah terdaftar. Identitas
     * (nama, NIS, rayon) selalu diambil dari record Student di database,
     * bukan dari input pengguna.
     */
    private function storeStudentAccount(Request $request): RedirectResponse
    {
        $studentRule = $request->user()->isRayonAdmin()
            ? ['required', 'integer', Rule::exists('students', 'id')->where('rayon_id', $request->user()->rayon_id)]
            : ['required', 'integer', Rule::exists('students', 'id')];

        $data = $request->validate([
            'student_id' => $studentRule,
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'username' => ['nullable', 'string', 'max:255', Rule::unique('users', 'username')],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $student = Student::with(['user', 'account'])->findOrFail($data['student_id']);

        $this->createStudentAccountFor($student, $data);

        return redirect()->route('users.rayon', $student->rayon_id)
            ->with('success', 'Akun siswa berhasil dibuat.');
    }

    /**
     * Buat akun siswa langsung dari halaman rayon. Rayon konteks berasal
     * dari route yang sudah diotorisasi policy viewRayon, bukan input.
     */
    public function storeRayonStudentAccount(Request $request, Rayon $rayon): RedirectResponse
    {
        abort_unless($request->user()->can('viewRayon', $rayon), 404);

        $data = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('rayon_id', $rayon->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'username' => ['nullable', 'string', 'max:255', Rule::unique('users', 'username')],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $student = Student::with(['user', 'account'])
            ->where('rayon_id', $rayon->id)
            ->findOrFail($data['student_id']);

        $this->createStudentAccountFor($student, $data);

        return redirect()->route('users.rayon', $rayon)
            ->with('success', 'Akun siswa berhasil dibuat.');
    }

    /**
     * Buat user siswa dari record Student yang sudah terdaftar,
     * menolak pembuatan akun kedua melalui kedua jalur relasi.
     *
     * @param  array{email: string, username: ?string, password: string}  $data
     */
    private function createStudentAccountFor(Student $student, array $data): User
    {
        if ($student->user_id !== null || $student->account !== null) {
            throw ValidationException::withMessages([
                'student_id' => 'Siswa ini sudah memiliki akun.',
            ]);
        }

        $username = $data['username'] ?? $student->nis;

        if (User::query()->where('username', $username)->exists()) {
            throw ValidationException::withMessages([
                'username' => 'Username sudah digunakan.',
            ]);
        }

        $user = User::create([
            'name' => $student->full_name,
            'email' => $data['email'],
            'username' => $username,
            'nis' => $student->nis,
            'password' => Hash::make($data['password']),
            'rayon_id' => $student->rayon_id,
            'siswa_id' => $student->id,
            'account_status' => 'Aktif',
            'must_change_password' => true,
        ]);
        $user->forceFill(['role' => 'student'])->save();

        $student->update(['user_id' => $user->id]);

        return $user;
    }

    public function assignRayon(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->can('assignRayon', $user), 404);

        $data = $request->validate([
            'rayon_id' => ['required', 'integer', Rule::exists('rayons', 'id')->where('is_active', true)],
        ]);

        DB::transaction(function () use ($request, $user, $data) {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            abort_unless($request->user()->can('assignRayon', $lockedUser), 404);

            $affected = User::query()
                ->whereKey($lockedUser->id)
                ->where('role', 'student')
                ->whereNull('rayon_id')
                ->whereNull('siswa_id')
                ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('students')->whereColumn('students.user_id', 'users.id'))
                ->update(['rayon_id' => $data['rayon_id']]);

            if ($affected !== 1) {
                throw ValidationException::withMessages([
                    'rayon_id' => 'Akun tidak lagi memenuhi syarat untuk ditetapkan rayonnya.',
                ]);
            }
        });

        return back()->with('success', 'Rayon akun berhasil ditetapkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->can('update', $user), 404);
        abort_if($user->isStudent() && ! $request->user()->isSuperAdmin(), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'username' => ['nullable', 'string', 'max:255', Rule::unique('users', 'username')->ignore($user->id)],
            'nis' => ['nullable', 'string', 'max:50', Rule::unique('users', 'nis')->ignore($user->id)],
            'rayon_id' => $user->role === 'admin'
                ? ['required', 'integer', Rule::exists('rayons', 'id')->where('is_active', true)]
                : ['prohibited'],
        ]);

        $attributes = [
            'name' => $data['name'],
            'email' => $data['email'],
            'username' => $data['username'] ?? null,
            'nis' => $data['nis'] ?? null,
        ];

        if ($user->role === 'admin') {
            $attributes['rayon_id'] = $data['rayon_id'];
        }

        $user->update($attributes);

        return to_route('users.index')->with('success', 'Akun pengguna berhasil diperbarui.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->withErrors(['password' => 'Tidak dapat mereset password akun sendiri melalui pengelolaan akun.']);
        }

        abort_unless($request->user()->can('update', $user), 404);

        $temporaryPassword = Str::random(12);

        $user->update([
            'password' => Hash::make($temporaryPassword),
            'must_change_password' => true,
        ]);

        return back()->with('success', "Password sementara untuk {$user->name}: {$temporaryPassword} - sampaikan kepada pemilik akun dan minta segera menggantinya.");
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->withErrors(['status' => 'Tidak dapat menonaktifkan atau mengaktifkan akun sendiri melalui pengelolaan akun.']);
        }

        abort_unless($request->user()->can('update', $user), 404);

        $newStatus = $user->isAccountActive() ? 'Dinonaktifkan' : 'Aktif';

        $user->update(['account_status' => $newStatus]);

        return back()->with('success', "Akun {$user->name} sekarang {$newStatus}.");
    }
}
