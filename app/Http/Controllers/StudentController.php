<?php

namespace App\Http\Controllers;

use App\Models\DutySchedule;
use App\Models\Rayon;
use App\Models\Student;
use App\Models\User;
use App\Support\CurrentRayon;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudentController extends Controller
{
    private const MAJORS = ['PPLG', 'DKV', 'TJKT', 'HTL', 'PMN', 'KLN', 'MPLB'];

    private const ROMBEL_PER_CLASS = 6;

    private const NIS_TAKEN_MESSAGE = 'NIS sudah digunakan, mohon untuk mengisi NIS berbeda!';

    public function index(Request $request): View
    {

        abort_unless($request->user()->can('viewAny', Student::class), 403);

        $rayonId = $this->currentRayon()->id;

        $students = Student::query()
            ->forRayon($rayonId)
            ->with(['user', 'account'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->toString();
                $query->where(function ($query) use ($search) {
                    $query->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('class_level'), fn ($query) => $query->where('class_level', $request->class_level))
            ->when($request->filled('major'), fn ($query) => $query->where('major', $request->major))
            ->when($request->filled('rombel'), fn ($query) => $query->where('rombel', $request->rombel))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $rombels = Student::query()->forRayon($rayonId)->select('rombel')->distinct()->orderBy('rombel')->pluck('rombel');

        return view('students.index', compact('students', 'rombels'));
    }

    public function friends(Request $request): View
    {
        abort_unless($request->user()->isStudent(), 403);

        $rayonId = $this->currentRayon()->id;

        $friends = Student::query()
            ->forRayon($rayonId)
            ->select(['id', 'rayon_id', 'nis', 'full_name', 'class_level', 'major', 'rombel'])
            ->with(['dutySchedules' => fn ($query) => $query->select(['id', 'student_id', 'type', 'day', 'duty_date'])->whereNull('file_path')->orderBy('type')->orderBy('day')])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->toString();
                $query->where(function ($query) use ($search) {
                    $query->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('class_level'), fn ($query) => $query->where('class_level', $request->class_level))
            ->when($request->filled('major'), fn ($query) => $query->where('major', $request->major))
            ->when($request->filled('rombel'), fn ($query) => $query->where('rombel', $request->rombel))
            ->orderBy('full_name')
            ->paginate(10)
            ->withQueryString();

        $rombels = Student::query()->forRayon($rayonId)->select('rombel')->distinct()->orderBy('rombel')->pluck('rombel');

        $ownStudentId = $request->user()->student?->id ?? $request->user()->siswa_id;

        return view('students.friends', compact('friends', 'rombels', 'ownStudentId'));
    }

    public function create(): View
    {
        return view('students.create');
    }

    public function search(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->query('q', ''));

        $students = Student::query()
            ->forRayon($this->currentRayon()->id)
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($query) use ($keyword) {
                    $query->where('full_name', 'like', "%{$keyword}%")
                        ->orWhere('nis', 'like', "%{$keyword}%");
                });
            })
            ->orderBy('full_name')
            ->limit(10)
            ->get(['id', 'nis', 'full_name', 'class_level', 'major', 'rombel']);

        return response()->json($students);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules($request), [
            'nis.unique' => self::NIS_TAKEN_MESSAGE,
        ]);

        $data['rayon_id'] = $this->currentRayon()->id;

        $student = Student::create($data);

        $this->createStudentAccount($student, $data);

        return to_route('students.index')->with('success', 'Data siswa berhasil ditambahkan.');
    }

    public function show(Request $request, Student $student): View
    {
        return $this->showProfile($request, $student);
    }

    public function profile(Request $request): View
    {
        $own = $request->user()->student ?? $request->user()->siswa;

        abort_unless($own, 404);

        return $this->showProfile($request, $own);
    }

    private function showProfile(Request $request, Student $student): View
    {
        abort_unless($request->user()->can('view', $student), 404);

        $student->loadMissing(['rayon', 'user', 'account']);

        $attendanceRecap = $student->attendances()
            ->select('category')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $attendanceTotal = (int) $attendanceRecap->sum();
        $attendancePercent = $attendanceTotal > 0
            ? (int) round(((int) ($attendanceRecap['Hadir'] ?? 0) / $attendanceTotal) * 100)
            : 0;

        $recentAttendances = $student->attendances()
            ->with('recordedBy')
            ->orderByDesc('attendance_date')
            ->limit(10)
            ->get();

        $ownStudentId = $request->user()->student?->id ?? $request->user()->siswa_id;
        $isOwnProfile = $ownStudentId !== null && $ownStudentId === $student->id;
        $canManageStudents = $request->user()->isAdmin();

        return view('students.show', compact('student', 'attendanceRecap', 'attendanceTotal', 'attendancePercent', 'recentAttendances', 'isOwnProfile', 'canManageStudents'));
    }

    public function edit(Student $student): View
    {
        abort_unless(auth()->user()->can('update', $student), 404);

        return view('students.edit', compact('student'));
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        abort_unless($request->user()->can('update', $student), 404);

        $data = $request->validate($this->rules($request, $student), [
            'nis.unique' => self::NIS_TAKEN_MESSAGE,
        ]);

        $student->update($data);

        $this->createStudentAccount($student, $data);

        return to_route('students.index')->with('success', 'Data siswa berhasil diperbarui.');
    }

    public function destroy(Student $student): RedirectResponse
    {
        abort_unless(auth()->user()->can('delete', $student), 404);

        DB::transaction(function () use ($student) {
            $lockedStudent = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $linkedAccount = $this->linkedStudentAccountForDeletion($lockedStudent);

            $linkedDutyIds = DutySchedule::query()
                ->where('student_id', $lockedStudent->id)
                ->whereNull('file_path')
                ->pluck('id');

            $legacyDutyIds = DutySchedule::query()
                ->where('rayon_id', $lockedStudent->rayon_id)
                ->whereNull('student_id')
                ->whereNull('file_path')
                ->where('rombel', $lockedStudent->rombel)
                ->where('members', $lockedStudent->full_name)
                ->pluck('id');

            $dutyIds = $linkedDutyIds->merge($legacyDutyIds)->unique()->values();

            if ($dutyIds->isNotEmpty()) {
                DutySchedule::query()->whereIn('id', $dutyIds)->delete();
            }

            $lockedStudent->delete();

            $linkedAccount?->delete();
        });

        return to_route('students.index')->with('success', 'Data siswa berhasil dihapus.');
    }

    private function linkedStudentAccountForDeletion(Student $student): ?User
    {
        $linkedAccountIds = User::query()
            ->where('siswa_id', $student->id)
            ->pluck('id')
            ->merge($student->user_id !== null ? [$student->user_id] : [])
            ->unique()
            ->values();

        if ($linkedAccountIds->count() > 1) {
            throw ValidationException::withMessages([
                'akun' => 'Data siswa tidak dapat dihapus karena relasi akun login siswa tidak konsisten. Periksa kembali relasi akun siswa tersebut.',
            ]);
        }

        if ($linkedAccountIds->isEmpty()) {
            return null;
        }

        $account = User::query()->whereKey($linkedAccountIds->first())->lockForUpdate()->firstOrFail();

        if (! $account->isStudent()) {
            throw ValidationException::withMessages([
                'akun' => 'Data siswa tidak dapat dihapus karena akun yang terhubung memiliki role selain Siswa. Periksa kembali relasi akun siswa tersebut.',
            ]);
        }

        if ($account->siswa_id !== null && (int) $account->siswa_id !== $student->id) {
            throw ValidationException::withMessages([
                'akun' => 'Data siswa tidak dapat dihapus karena akun login yang terhubung menunjuk ke data siswa lain. Periksa kembali relasi akun siswa tersebut.',
            ]);
        }

        if (Student::query()->where('user_id', $account->id)->whereKeyNot($student->id)->exists()) {
            throw ValidationException::withMessages([
                'akun' => 'Data siswa tidak dapat dihapus karena akun login yang terhubung juga tertaut ke data siswa lain. Periksa kembali relasi akun siswa tersebut.',
            ]);
        }

        if ($account->uploadedSchedules()->exists() || $account->createdEvents()->exists()) {
            throw ValidationException::withMessages([
                'akun' => 'Data siswa tidak dapat dihapus karena akun login yang terhubung masih memiliki data jadwal atau kegiatan yang tersimpan. Hapus atau pindahkan data tersebut terlebih dahulu.',
            ]);
        }

        return $account;
    }

    private function rules(Request $request, ?Student $student = null): array
    {
        $linkedAccountId = $student?->account?->id ?? $student?->user_id;
        $hasLinkedAccount = $linkedAccountId !== null;

        return [
            'nis' => ['required', 'string', 'max:50', Rule::unique('students', 'nis')->ignore($student?->id)],
            'full_name' => ['required', 'string', 'max:255'],
            'class_level' => ['required', Rule::in(['X', 'XI', 'XII'])],
            'major' => ['required', Rule::in(self::MAJORS)],
            'rombel' => ['required', 'string', 'max:50', $this->rombelRule($request)],
            'phone' => ['nullable', 'string', 'max:30'],
            'account_email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($linkedAccountId)],

            'account_password' => $hasLinkedAccount
                ? ['nullable', 'string', 'min:8']
                : ['nullable', 'required_with:account_email', 'string', 'min:8'],
        ];
    }

    private function createStudentAccount(Student $student, array $data): void
    {
        if ($student->account !== null) {
            if ($student->user_id === null) {
                $student->update(['user_id' => $student->account->id]);
            }

            return;
        }

        if ($student->user_id !== null || empty($data['account_email'] ?? null)) {
            return;
        }

        $user = User::create([
            'rayon_id' => $student->rayon_id,
            'name' => $student->full_name,
            'email' => $data['account_email'],
            'nis' => $student->nis,
            'password' => Hash::make($data['account_password']),
            'username' => $student->nis,
            'siswa_id' => $student->id,
            'account_status' => 'Aktif',
            'must_change_password' => false,
        ]);
        $user->forceFill(['role' => 'student'])->save();

        $student->update(['user_id' => $user->id]);
    }

    public function resetPassword(Student $student): RedirectResponse
    {
        abort_unless(auth()->user()->can('manageStudentAccount', $student), 404);

        $account = $student->account ?? $student->user;

        if ($account === null) {
            return back()->withErrors(['password' => 'Siswa ini belum memiliki akun login.']);
        }

        if ($student->user_id === null) {
            $student->update(['user_id' => $account->id]);
        }

        $temporaryPassword = Str::random(10);

        $account->update([
            'password' => Hash::make($temporaryPassword),
            'must_change_password' => true,
        ]);

        return back()->with('success', "Password sementara untuk {$student->full_name}: {$temporaryPassword} - sampaikan kepada siswa dan minta segera menggantinya.");
    }

    public function storeAccount(Student $student): RedirectResponse
    {
        abort_unless(auth()->user()->can('manageStudentAccount', $student), 404);

        $credentials = $this->generateAccountFor($student);

        if ($credentials === null) {
            return back()->withErrors(['akun' => 'Siswa ini sudah memiliki akun.']);
        }

        return back()
            ->with('success', "Akun untuk {$student->full_name} berhasil dibuat.")
            ->with('generatedAccounts', [$credentials]);
    }

    public function generateAccounts(Request $request): RedirectResponse
    {
        $rayonId = $this->currentRayon()->id;

        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['required', 'integer', Rule::exists('students', 'id')->where('rayon_id', $rayonId)],
        ]);

        $created = [];
        $skipped = 0;

        foreach (array_unique($data['student_ids']) as $studentId) {
            $student = Student::query()->forRayon($rayonId)->findOrFail($studentId);

            abort_unless($request->user()->can('manageStudentAccount', $student), 404);
            $credentials = $this->generateAccountFor($student);

            if ($credentials === null) {
                $skipped++;

                continue;
            }

            $created[] = $credentials;
        }

        return back()
            ->with('success', 'Berhasil membuat '.count($created).' akun siswa.'.($skipped > 0 ? " {$skipped} siswa dilewati karena sudah memiliki akun." : ''))
            ->with('generatedAccounts', $created);
    }

    public function toggleAccountStatus(Student $student): RedirectResponse
    {
        abort_unless(auth()->user()->can('manageStudentAccount', $student), 404);

        $user = $student->account ?? $student->user;

        if ($user === null) {
            return back()->withErrors(['akun' => 'Siswa ini belum memiliki akun.']);
        }

        $newStatus = $user->isAccountActive() ? 'Dinonaktifkan' : 'Aktif';

        $user->update(['account_status' => $newStatus]);

        return back()->with('success', "Akun {$student->full_name} sekarang {$newStatus}.");
    }

    private function generateAccountFor(Student $student): ?array
    {
        $email = $student->nis.'@siswa.rayon.local';

        if ($student->user_id !== null
            || $student->account !== null
            || User::query()->where('username', $student->nis)->orWhere('email', $email)->exists()) {
            return null;
        }

        $temporaryPassword = Str::random(12);

        $user = User::create([
            'rayon_id' => $student->rayon_id,
            'name' => $student->full_name,
            'email' => $email,
            'nis' => $student->nis,
            'password' => Hash::make($temporaryPassword),
            'username' => $student->nis,
            'siswa_id' => $student->id,
            'account_status' => 'Aktif',
            'must_change_password' => true,
        ]);
        $user->forceFill(['role' => 'student'])->save();

        $student->update(['user_id' => $user->id]);

        return [
            'name' => $student->full_name,
            'username' => $student->nis,
            'password' => $temporaryPassword,
        ];
    }

    private function currentRayon(): Rayon
    {
        $rayon = app(CurrentRayon::class)->get();

        abort_if($rayon === null, 403, 'Rayon aktif tidak tersedia untuk akun Anda. Hubungi pengelola teknis.');

        return $rayon;
    }

    private function rombelRule(Request $request): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($request): void {
            $class = (string) $request->input('class_level');
            $major = (string) $request->input('major');
            $pattern = '/^'.preg_quote($major, '/').' '.preg_quote($class, '/').'-([1-'.self::ROMBEL_PER_CLASS.'])$/';

            if (! preg_match($pattern, (string) $value)) {
                $fail('Rombel harus sesuai format [JURUSAN] [KELAS]-[NOMOR] dan cocok dengan kelas serta jurusan yang dipilih.');
            }
        };
    }
}
