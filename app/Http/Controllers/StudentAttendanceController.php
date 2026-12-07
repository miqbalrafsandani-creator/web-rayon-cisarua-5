<?php

namespace App\Http\Controllers;

use App\Models\Rayon;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Support\CurrentRayon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentAttendanceController extends Controller
{
    /**
     * Pesan validasi ketika kehadiran siswa pada tanggal tersebut sudah diinput.
     */
    private const DUPLICATE_MESSAGE = 'Kehadiran siswa untuk tanggal ini sudah diinput.';

    public function index(Request $request): View
    {
        $attendanceDate = $this->selectedAttendanceDate($request);
        $today = Carbon::today()->locale('id');
        $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY);

        $rayonId = $this->currentRayon()->id;

        $personalId = $request->user()->canManageRayon() ? null : $request->user()->student?->id ?? $request->user()->siswa_id;
        $recapPersonalId = $request->user()->canManageRayon() ? null : $personalId ?? -1;

        $attendanceStudents = Student::query()
            ->forRayon($rayonId)
            ->with(['attendances' => fn ($query) => $query->whereDate('attendance_date', $attendanceDate)])
            ->when(! $request->user()->canManageRayon(), fn ($query) => $query->whereKey($personalId ?? -1))
            ->when($request->filled('att_search'), function ($query) use ($request) {
                $search = $request->string('att_search')->toString();
                $query->where(function ($query) use ($search) {
                    $query->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('att_class_level'), fn ($query) => $query->where('class_level', $request->string('att_class_level')->toString()))
            ->when($request->filled('att_major'), fn ($query) => $query->where('major', $request->string('att_major')->toString()))
            ->when($request->filled('att_rombel'), fn ($query) => $query->where('rombel', $request->string('att_rombel')->toString()))
            ->when($request->filled('att_category'), function ($query) use ($request, $attendanceDate) {
                $category = $request->string('att_category')->toString();

                if ($category === 'belum') {
                    $query->whereDoesntHave('attendances', fn ($query) => $query->whereDate('attendance_date', $attendanceDate));
                } else {
                    $query->whereHas('attendances', fn ($query) => $query
                        ->whereDate('attendance_date', $attendanceDate)
                        ->where('category', $category));
                }
            })
            ->orderBy('full_name')
            ->paginate(10, ['*'], 'attendance_page')
            ->withQueryString();

        return view('attendances.index', [
            'rombels' => Student::query()->forRayon($rayonId)->select('rombel')->distinct()->orderBy('rombel')->pluck('rombel'),
            'attendanceStudents' => $attendanceStudents,
            'attendanceDate' => $attendanceDate,
            'attendanceCategories' => StudentAttendance::CATEGORIES,
            'attendanceRecap' => $this->attendanceRecap($attendanceDate, $recapPersonalId, $rayonId),
            'attendanceWeekRecap' => $this->weeklyAttendanceRecap($today, $recapPersonalId, $rayonId),
            'attendanceWeekStart' => $weekStart,
            'attendanceWeekEnd' => $weekStart->copy()->addDays(6),
        ]);
    }

    public function bulkIndex(Request $request): View
    {
        $attendanceDate = $this->selectedAttendanceDate($request);
        $rayonId = $this->currentRayon()->id;

        $bulkStudents = Student::query()
            ->forRayon($rayonId)
            ->with(['attendances' => fn ($query) => $query->whereDate('attendance_date', $attendanceDate)])
            ->when($request->filled('bulk_search'), function ($query) use ($request) {
                $search = $request->string('bulk_search')->toString();
                $query->where(function ($query) use ($search) {
                    $query->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('bulk_class_level'), fn ($query) => $query->where('class_level', $request->string('bulk_class_level')->toString()))
            ->when($request->filled('bulk_major'), fn ($query) => $query->where('major', $request->string('bulk_major')->toString()))
            ->when($request->filled('bulk_rombel'), fn ($query) => $query->where('rombel', $request->string('bulk_rombel')->toString()))
            ->orderBy('full_name')
            ->get();

        return view('attendances.bulk', [
            'rombels' => Student::query()->forRayon($rayonId)->select('rombel')->distinct()->orderBy('rombel')->pluck('rombel'),
            'bulkStudents' => $bulkStudents,
            'attendanceDate' => $attendanceDate,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => [
                'required',
                'integer',
                Rule::exists('students', 'id')->where('rayon_id', $this->currentRayon()->id),
                Rule::unique('student_attendances', 'siswa_id')
                    ->where(fn ($query) => $query->whereDate('attendance_date', $request->input('attendance_date'))),
            ],
            'attendance_date' => ['required', 'date'],
            'category' => ['required', Rule::in(StudentAttendance::CATEGORIES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'student_id.unique' => self::DUPLICATE_MESSAGE,
        ]);

        $attendance = StudentAttendance::create([
            'siswa_id' => $data['student_id'],
            'attendance_date' => Carbon::parse($data['attendance_date'])->format('Y-m-d'),
            'category' => $data['category'],
            'notes' => $data['notes'] ?? null,
            'recorded_by' => $request->user()->id,
        ]);

        return to_route('attendances.index', ['att_date' => $attendance->attendance_date->format('Y-m-d')])
            ->with('success', 'Kehadiran siswa berhasil ditambahkan.');
    }

    public function bulkStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'attendance_date' => ['required', 'date'],
            'attendances' => ['nullable', 'array'],
            'attendances.*.category' => ['nullable', Rule::in(StudentAttendance::CATEGORIES)],
            'attendances.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $date = Carbon::parse($data['attendance_date'])->format('Y-m-d');
        $rayonId = $this->currentRayon()->id;

        $candidateIds = collect($data['attendances'] ?? [])
            ->filter(fn ($row) => ! empty($row['category'] ?? null))
            ->keys()
            ->map(fn ($id) => (int) $id);

        $validStudentIds = Student::query()
            ->forRayon($rayonId)
            ->whereIn('id', $candidateIds)
            ->pluck('id');

        if ($validStudentIds->count() !== $candidateIds->count()) {
            return back()->withErrors(['attendances' => 'Sebagian siswa yang dipilih tidak berada di rayon aktif.'])->withInput();
        }

        $saved = DB::transaction(function () use ($data, $date, $request, $rayonId) {
            $count = 0;

            foreach ($data['attendances'] ?? [] as $studentId => $row) {
                if (empty($row['category'] ?? null)) {
                    continue;
                }

                $attendance = StudentAttendance::query()
                    ->forRayon($rayonId)
                    ->where('siswa_id', (int) $studentId)
                    ->whereDate('attendance_date', $date)
                    ->first();

                if ($attendance) {
                    $attendance->update([
                        'category' => $row['category'],
                        'notes' => $row['notes'] ?? null,
                        'recorded_by' => $request->user()->id,
                    ]);
                } else {
                    StudentAttendance::create([
                        'siswa_id' => (int) $studentId,
                        'attendance_date' => $date,
                        'category' => $row['category'],
                        'notes' => $row['notes'] ?? null,
                        'recorded_by' => $request->user()->id,
                    ]);
                }

                $count++;
            }

            return $count;
        });

        return to_route('attendances.index', ['att_date' => $date])
            ->with('success', "Berhasil menyimpan kehadiran {$saved} siswa.");
    }

    public function export(Request $request): StreamedResponse
    {
        $date = $this->selectedAttendanceDate($request);
        $category = trim((string) $request->query('att_category', ''));
        $rayonId = $this->currentRayon()->id;

        $rows = [];

        if ($category === 'belum') {
            $students = Student::query()
                ->forRayon($rayonId)
                ->whereDoesntHave('attendances', fn ($query) => $query->whereDate('attendance_date', $date))
                ->when($request->filled('att_search'), function ($query) use ($request) {
                    $search = $request->string('att_search')->toString();
                    $query->where(function ($query) use ($search) {
                        $query->where('full_name', 'like', "%{$search}%")
                            ->orWhere('nis', 'like', "%{$search}%");
                    });
                })
                ->when($request->filled('att_class_level'), fn ($query) => $query->where('class_level', $request->string('att_class_level')->toString()))
                ->when($request->filled('att_major'), fn ($query) => $query->where('major', $request->string('att_major')->toString()))
                ->when($request->filled('att_rombel'), fn ($query) => $query->where('rombel', $request->string('att_rombel')->toString()))
                ->orderBy('full_name')
                ->get();

            foreach ($students as $student) {
                $rows[] = [$date->format('Y-m-d'), $student->full_name, $student->nis, $student->class_level, $student->major, $student->rombel, 'Belum Diisi', '', ''];
            }
        } else {
            $attendances = StudentAttendance::query()
                ->forRayon($rayonId)
                ->with(['student', 'recordedBy'])
                ->whereDate('attendance_date', $date)
                ->when($category !== '', fn ($query) => $query->where('category', $category))
                ->when($request->filled('att_search'), function ($query) use ($request) {
                    $search = $request->string('att_search')->toString();
                    $query->whereHas('student', function ($query) use ($search) {
                        $query->where('full_name', 'like', "%{$search}%")
                            ->orWhere('nis', 'like', "%{$search}%");
                    });
                })
                ->when($request->filled('att_class_level'), fn ($query) => $query->whereHas('student', fn ($query) => $query->where('class_level', $request->string('att_class_level')->toString())))
                ->when($request->filled('att_major'), fn ($query) => $query->whereHas('student', fn ($query) => $query->where('major', $request->string('att_major')->toString())))
                ->when($request->filled('att_rombel'), fn ($query) => $query->whereHas('student', fn ($query) => $query->where('rombel', $request->string('att_rombel')->toString())))
                ->orderBy('id')
                ->get();

            foreach ($attendances as $attendance) {
                $rows[] = [
                    $date->format('Y-m-d'),
                    $attendance->student?->full_name ?? '-',
                    $attendance->student?->nis ?? '-',
                    $attendance->student?->class_level ?? '-',
                    $attendance->student?->major ?? '-',
                    $attendance->student?->rombel ?? '-',
                    $attendance->category,
                    $attendance->notes ?? '',
                    $attendance->recordedBy?->name ?? '',
                ];
            }
        }

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Tanggal', 'Nama Siswa', 'NIS', 'Kelas', 'Jurusan', 'Rombel', 'Kehadiran', 'Keterangan', 'Diinput Oleh']);

            foreach ($rows as $row) {
                fputcsv($output, $row);
            }

            fclose($output);
        }, 'kehadiran-'.$date->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function edit(StudentAttendance $attendance): View
    {
        abort_unless(auth()->user()->can('view', $attendance), 404);

        $attendance->load('student');

        return view('attendances.edit', compact('attendance'));
    }

    public function update(Request $request, StudentAttendance $attendance): RedirectResponse
    {
        abort_unless($request->user()->can('update', $attendance), 404);

        $request->merge(['siswa_id' => $attendance->siswa_id]);

        $data = $request->validate([
            'attendance_date' => ['required', 'date'],
            'category' => ['required', Rule::in(StudentAttendance::CATEGORIES)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'siswa_id' => [
                Rule::unique('student_attendances', 'siswa_id')
                    ->ignore($attendance->id)
                    ->where(fn ($query) => $query->whereDate('attendance_date', $request->input('attendance_date'))),
            ],
        ], [
            'siswa_id.unique' => self::DUPLICATE_MESSAGE,
        ]);

        $attendance->update([
            'attendance_date' => Carbon::parse($data['attendance_date'])->format('Y-m-d'),
            'category' => $data['category'],
            'notes' => $data['notes'] ?? null,
            'recorded_by' => $request->user()->id,
        ]);

        return to_route('attendances.index', ['att_date' => $attendance->attendance_date->format('Y-m-d')])
            ->with('success', 'Kehadiran siswa berhasil diperbarui.');
    }

    public function destroy(StudentAttendance $attendance): RedirectResponse
    {
        abort_unless(auth()->user()->can('delete', $attendance), 404);

        $date = $attendance->attendance_date->format('Y-m-d');
        $attendance->delete();

        return to_route('attendances.index', ['att_date' => $date])
            ->with('success', 'Kehadiran siswa berhasil dihapus.');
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
     * Tanggal kehadiran terpilih dari filter, default hari ini.
     */
    private function selectedAttendanceDate(Request $request): Carbon
    {
        $rawDate = trim((string) $request->query('att_date', ''));

        if ($rawDate === '') {
            return Carbon::today()->locale('id');
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $rawDate)->startOfDay()->locale('id');
        } catch (\Throwable) {
            return Carbon::today()->locale('id');
        }
    }

    /**
     * Rekap kehadiran per kategori untuk tanggal terpilih, dihitung dari siswa unik.
     *
     * @return array<string, int>
     */
    private function attendanceRecap(Carbon $date, ?int $studentId = null, ?int $rayonId = null): array
    {
        $counts = StudentAttendance::query()
            ->when($rayonId !== null, fn ($query) => $query->forRayon($rayonId))
            ->whereDate('attendance_date', $date)
            ->when($studentId !== null, fn ($query) => $query->where('siswa_id', $studentId))
            ->select('category')
            ->selectRaw('COUNT(DISTINCT siswa_id) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $recordedStudents = StudentAttendance::query()
            ->when($rayonId !== null, fn ($query) => $query->forRayon($rayonId))
            ->whereDate('attendance_date', $date)
            ->when($studentId !== null, fn ($query) => $query->where('siswa_id', $studentId))
            ->distinct()
            ->count('siswa_id');

        $recap = [];

        foreach (['Hadir', 'Izin', 'Sakit', 'PKL', 'Dispensasi', 'Alfa'] as $category) {
            $recap[$category] = (int) ($counts[$category] ?? 0);
        }

        $totalStudents = $studentId !== null ? ($studentId > 0 ? 1 : 0) : Student::query()
            ->when($rayonId !== null, fn ($query) => $query->forRayon($rayonId))
            ->count();
        $recap['Belum Diisi'] = max($totalStudents - $recordedStudents, 0);

        return $recap;
    }

    /**
     * Rekap kehadiran per kategori untuk minggu berjalan, dihitung dari catatan kehadiran.
     *
     * @return array<string, int>
     */
    private function weeklyAttendanceRecap(Carbon $date, ?int $studentId = null, ?int $rayonId = null): array
    {
        $counts = StudentAttendance::query()
            ->when($rayonId !== null, fn ($query) => $query->forRayon($rayonId))
            ->forWeek($date)
            ->when($studentId !== null, fn ($query) => $query->where('siswa_id', $studentId))
            ->select('category')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $recap = [];

        foreach (StudentAttendance::CATEGORIES as $category) {
            $recap[$category] = (int) ($counts[$category] ?? 0);
        }

        return $recap;
    }
}
