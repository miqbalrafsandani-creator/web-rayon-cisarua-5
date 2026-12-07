<?php

namespace App\Http\Controllers;

use App\Models\Rayon;
use App\Models\User;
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

        $users = User::query()
            ->with('rayon')
            ->when($request->user()->isCentralAdmin(), fn ($query) => $query->whereIn('role', ['admin', 'student']))
            ->latest()
            ->paginate(10)
            ->withQueryString();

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
            ? Rayon::query()->where('is_active', true)->orderBy('name')->get()
            : collect();

        return view('users.index', compact('users', 'orphanUsers', 'activeRayons'));
    }

    public function store(Request $request): RedirectResponse
    {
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
        abort_if($user->isStudent(), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'username' => ['nullable', 'string', 'max:255', Rule::unique('users', 'username')->ignore($user->id)],
            'nis' => ['nullable', 'string', 'max:50', Rule::unique('users', 'nis')->ignore($user->id)],
            'rayon_id' => $user->role === 'admin'
                ? ['required', 'integer', Rule::exists('rayons', 'id')->where('is_active', true)]
                : ['prohibited'],
        ]);

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'username' => $data['username'] ?? null,
            'nis' => $data['nis'] ?? null,
            'rayon_id' => $user->role === 'admin' ? $data['rayon_id'] : null,
        ]);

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
