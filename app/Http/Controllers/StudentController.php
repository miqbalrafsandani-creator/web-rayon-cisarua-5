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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentController extends Controller
{
    /**
     * Daftar jurusan yang tersedia.
     */
    private const MAJORS = ['PPLG', 'DKV', 'TJKT', 'HTL', 'PMN', 'KLN', 'MPLB'];

    /**
     * Jumlah rombel maksimal untuk setiap kombinasi kelas dan jurusan.
     */
    private const ROMBEL_PER_CLASS = 6;

    /**
     * Pesan validasi ketika NIS sudah dipakai.
     */
    private const NIS_TAKEN_MESSAGE = 'NIS sudah digunakan, mohon untuk mengisi NIS berbeda!';

    public function index(Request $request): View|RedirectResponse
    {
        if (! $request->user()->canManageRayon()) {
            $own = $request->user()->student ?? $request->user()->siswa;

            if ($own) {
                return redirect()->route('students.show', $own);
            }

            abort(403);
        }

        $rayonId = $this->currentRayon()->id;

        $students = Student::query()
            ->forRayon($rayonId)
            ->with('user')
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

        $unaccountedStudents = Student::query()
            ->forRayon($rayonId)
            ->whereNull('user_id')
            ->whereDoesntHave('account')
            ->when($request->filled('acc_class_level'), fn ($query) => $query->where('class_level', $request->string('acc_class_level')->toString()))
            ->when($request->filled('acc_major'), fn ($query) => $query->where('major', $request->string('acc_major')->toString()))
            ->when($request->filled('acc_rombel'), fn ($query) => $query->where('rombel', $request->string('acc_rombel')->toString()))
            ->orderBy('full_name')
            ->get();

        return view('students.index', compact('students', 'rombels', 'unaccountedStudents'));
    }

    public function create(): View
    {
        return view('students.create');
    }

    /**
     * Pencarian siswa untuk dropdown pencarian pada halaman piket.
     */
    public function search(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->query('q', ''));

        $students = Student::query()
            ->forRayon($this->currentRayon()->id)
            ->when(! $request->user()->canManageRayon(), fn ($query) => $query->whereKey($request->user()->student?->id ?? $request->user()->siswa_id ?? -1))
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

    public function show(Student $student): View
    {
        abort_unless(auth()->user()->can('view', $student), 404);

        $rayonId = $this->currentRayon()->id;

        $weekdayOrder = [
            'Senin' => 0,
            'Selasa' => 1,
            'Rabu' => 2,
            'Kamis' => 3,
            'Jumat' => 4,
        ];

        $prepareDuties = function ($duties) use ($weekdayOrder) {
            foreach ($duties as $duty) {
                $occurrenceDate = $duty->duty_date
                    ?? Carbon::today()->locale('id')->startOfWeek(Carbon::MONDAY)->addDays($weekdayOrder[$duty->day] ?? 0);

                $duty->setAttribute('occurrence_date', $occurrenceDate);
                $duty->setAttribute('current_execution', $duty->executions->first(
                    fn ($execution) => $execution->execution_date->format('Y-m-d') === $occurrenceDate->format('Y-m-d'),
                ));
            }

            return $duties->sortBy(fn ($duty) => $weekdayOrder[$duty->day] ?? 99)->values();
        };

        $rayonDuties = $prepareDuties(
            DutySchedule::query()
                ->forRayon($rayonId)
                ->where('type', 'rayon')
                ->whereNull('file_path')
                ->where(fn ($query) => $query->where('student_id', $student->id)->orWhere('members', 'like', "%{$student->full_name}%"))
                ->with('executions')
                ->orderBy('id')
                ->get(),
        );

        $toiletDuties = $prepareDuties(
            DutySchedule::query()
                ->forRayon($rayonId)
                ->where('type', 'toilet')
                ->whereNull('file_path')
                ->where(fn ($query) => $query->where('student_id', $student->id)->orWhere('members', 'like', "%{$student->full_name}%"))
                ->with('executions')
                ->orderBy('id')
                ->get(),
        );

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

        return view('students.show', compact('student', 'rayonDuties', 'toiletDuties', 'attendanceRecap', 'attendanceTotal', 'attendancePercent', 'recentAttendances'));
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

        $student->delete();

        return to_route('students.index')->with('success', 'Data siswa berhasil dihapus.');
    }

    /**
     * Aturan validasi data siswa.
     *
     * @return array<string, array<int, mixed>>
     */
    private function rules(Request $request, ?Student $student = null): array
    {
        return [
            'nis' => ['required', 'string', 'max:50', Rule::unique('students', 'nis')->ignore($student?->id)],
            'full_name' => ['required', 'string', 'max:255'],
            'class_level' => ['required', Rule::in(['X', 'XI', 'XII'])],
            'major' => ['required', Rule::in(self::MAJORS)],
            'rombel' => ['required', 'string', 'max:50', $this->rombelRule($request)],
            'phone' => ['nullable', 'string', 'max:30'],
            'account_email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($student?->user_id)],
            'account_password' => ['nullable', 'required_with:account_email', 'string', 'min:8'],
        ];
    }

    /**
     * Buat akun login siswa dari form bila email diisi dan siswa belum punya akun.
     *
     * @param  array<string, mixed>  $data
     */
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
        $isGlobalOperator = $request->user()->isGlobalOperator();
        $rayonId = $this->currentRayon()->id;

        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => $isGlobalOperator
                ? ['required', 'integer', 'exists:students,id']
                : ['required', 'integer', Rule::exists('students', 'id')->where('rayon_id', $rayonId)],
        ]);

        $created = [];
        $skipped = 0;

        foreach (array_unique($data['student_ids']) as $studentId) {
            $student = $isGlobalOperator
                ? Student::findOrFail($studentId)
                : Student::query()->forRayon($rayonId)->findOrFail($studentId);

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

    /**
     * Buat akun login dengan password sementara acak untuk siswa yang belum punya akun.
     *
     * @return array{name: string, username: string, password: string}|null
     */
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

    /**
     * Rayon konteks dari server (bukan dari input), seperti DashboardController.
     */
    private function currentRayon(): Rayon
    {
        $rayon = app(CurrentRayon::class)->get();

        abort_if($rayon === null, 403, 'Rayon aktif tidak tersedia untuk akun Anda. Hubungi Super Admin.');

        return $rayon;
    }

    /**
     * Pastikan rombel yang dipilih sesuai dengan format [JURUSAN] [KELAS]-[NOMOR].
     */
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
