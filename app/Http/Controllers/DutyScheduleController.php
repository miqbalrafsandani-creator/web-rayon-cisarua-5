<?php

namespace App\Http\Controllers;

use App\Models\DutyExecution;
use App\Models\DutySchedule;
use App\Models\Rayon;
use App\Models\Student;
use App\Support\CurrentRayon;
use App\Support\XlsxWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DutyScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $duties = DutySchedule::query()
            ->forRayon($this->currentRayon()->id)
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->type))
            ->when($request->filled('day'), fn ($query) => $query->where('day', $request->day))
            ->orderByDesc('duty_date')
            ->orderBy('day')
            ->orderBy('type')
            ->paginate(10)
            ->withQueryString();

        return view('duties.index', compact('duties'));
    }

    public function rayon(Request $request): View
    {
        return $this->dutyPage($request, 'rayon');
    }

    public function toilet(Request $request): View
    {
        return $this->dutyPage($request, 'toilet');
    }

    public function rayonHistory(Request $request): View
    {
        return $this->history($request, 'rayon');
    }

    public function toiletHistory(Request $request): View
    {
        return $this->history($request, 'toilet');
    }

    private function dutyPage(Request $request, string $type): View
    {
        $weekdays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];
        $today = Carbon::today()->locale('id');
        $todayWeekday = $today->dayName;

        $requestedDay = trim((string) $request->query('day', ''));

        $showAllDays = false;
        $selectedDay = '';

        if ($requestedDay === 'semua') {
            $showAllDays = true;
            $selectedDate = $today;
        } elseif (in_array($requestedDay, $weekdays, true)) {
            $selectedDay = $requestedDay;
            $selectedDate = $this->occurrenceDateForDay($selectedDay);
        } elseif ($request->filled('date')) {
            $selectedDate = $this->selectedDate($request);
            $selectedDay = in_array($selectedDate->dayName, $weekdays, true) ? $selectedDate->dayName : '';

            if (! $this->isValidDateInput($request)) {
                $selectedDate = $today;
                $selectedDay = '';
            }

            $showAllDays = $selectedDay === '';
        } elseif (in_array($todayWeekday, $weekdays, true)) {
            $selectedDay = $todayWeekday;
            $selectedDate = $today;
        } else {
            $showAllDays = true;
            $selectedDate = $today;
        }

        $weekStart = $selectedDate->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6);
        $weekday = $selectedDate->locale('id')->dayName;

        $rayonId = $this->currentRayon()->id;

        $studentDuties = DutySchedule::query()
            ->forRayon($rayonId)
            ->where('type', $type)
            ->whereNull('file_path')
            ->when($showAllDays, function ($query) use ($weekStart, $weekEnd, $weekdays) {
                $query->where(function ($query) use ($weekStart, $weekEnd, $weekdays) {
                    $query->where(fn ($query) => $query->whereDate('duty_date', '>=', $weekStart)->whereDate('duty_date', '<=', $weekEnd))
                        ->orWhere(fn ($query) => $query->whereNull('duty_date')->whereIn('day', $weekdays));
                });
            }, function ($query) use ($selectedDate, $weekday) {
                $query->where(function ($query) use ($selectedDate, $weekday) {
                    $query->whereDate('duty_date', $selectedDate)
                        ->orWhere(fn ($query) => $query->whereNull('duty_date')->where('day', $weekday));
                });
            })
            ->with([
                'student',
                'executions' => fn ($query) => $query->whereDate('execution_date', '>=', $weekStart)->whereDate('execution_date', '<=', $weekEnd),
            ])
            ->orderBy('id')
            ->get();

        $order = array_flip($weekdays);

        $studentDuties = $studentDuties
            ->map(function ($duty) use ($weekStart, $order) {
                $occurrenceDate = $duty->duty_date
                    ?? $weekStart->copy()->addDays($order[$duty->day] ?? 0);

                $duty->setAttribute('occurrence_date', $occurrenceDate);
                $duty->setAttribute('current_execution', $duty->executions->first(
                    fn ($execution) => $execution->execution_date->format('Y-m-d') === $occurrenceDate->format('Y-m-d'),
                ));

                return $duty;
            })
            ->sortBy(fn ($duty) => [$order[$duty->day] ?? 99, $duty->id])
            ->values();

        $fileDuties = DutySchedule::query()
            ->forRayon($rayonId)
            ->where('type', $type)
            ->whereNotNull('file_path')
            ->latest()
            ->get();

        return view('duties.'.$type, [
            'studentDuties' => $studentDuties,
            'fileDuties' => $fileDuties,
            'selectedDate' => $selectedDate,
            'selectedDay' => $selectedDay,
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'dutyRecap' => $this->dutyRecap($type, $selectedDate, null, $rayonId),
        ]);
    }

    private function history(Request $request, string $type): View
    {
        $selectedDay = trim((string) $request->query('day', ''));
        $weekdays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];

        $search = trim((string) $request->query('search', ''));

        $rayonId = $this->currentRayon()->id;

        if (! in_array($selectedDay, $weekdays, true) && $search !== '') {
            $matchedSchedule = DutySchedule::query()
                ->forRayon($rayonId)
                ->where('type', $type)
                ->whereNull('file_path')
                ->where(function ($query) use ($search) {
                    $query->whereHas('student', fn ($query) => $query
                        ->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%"))
                        ->orWhere('members', 'like', "%{$search}%");
                })
                ->orderBy('id')
                ->first();

            $selectedDay = $matchedSchedule
                ? ($matchedSchedule->duty_date?->locale('id')->dayName ?? $matchedSchedule->day ?? '')
                : '';
        }

        if (! in_array($selectedDay, $weekdays, true)) {
            $selectedDay = '';
        }

        $recapDate = $selectedDay !== ''
            ? $this->occurrenceDateForDay($selectedDay)
            : $this->selectedDate($request, Carbon::yesterday()->locale('id'));

        $personalId = $request->user()->isAdmin() ? null : ($request->user()->student?->id ?? $request->user()->siswa_id ?? -1);

        $rangeStart = $recapDate->copy()->startOfDay();
        $rangeEnd = $rangeStart->copy();

        $matchesStudent = function (?Student $student, ?string $memberName) use ($search): bool {
            if ($search === '') {
                return true;
            }

            foreach (array_filter([$student?->full_name, $memberName]) as $name) {
                if (stripos($name, $search) !== false) {
                    return true;
                }
            }

            return stripos($student?->nis ?? '', $search) !== false;
        };

        $rows = [];

        $executions = DutyExecution::query()
            ->forRayon($rayonId)
            ->where('type', $type)
            ->when($personalId !== null, fn ($query) => $query->where('siswa_id', $personalId))
            ->whereDate('execution_date', '>=', $rangeStart)
            ->whereDate('execution_date', '<=', $rangeEnd)
            ->with(['student', 'dutySchedule'])
            ->orderByDesc('execution_date')
            ->orderBy('id')
            ->get();

        $executionKeys = [];

        foreach ($executions as $execution) {
            $executionKeys[$execution->siswa_id.'|'.$execution->execution_date->format('Y-m-d')] = $execution;

            if (! $matchesStudent($execution->student, null)) {
                continue;
            }

            $rows[] = (object) [
                'execution' => $execution,
                'dutySchedule' => $execution->dutySchedule,
                'student' => $execution->student,
                'execution_date' => $execution->execution_date,
                'type' => $type,
                'status' => $execution->status,
                'notes' => $execution->notes,
                'duty_task' => $execution->dutySchedule?->duty_task,
            ];
        }

        $schedules = DutySchedule::query()
            ->forRayon($rayonId)
            ->where('type', $type)
            ->whereNull('file_path')
            ->when($personalId !== null, fn ($query) => $query->where('student_id', $personalId))
            ->where(function ($query) use ($rangeStart, $rangeEnd) {
                $query->where(fn ($query) => $query->whereDate('duty_date', '>=', $rangeStart)->whereDate('duty_date', '<=', $rangeEnd))
                    ->orWhereNull('duty_date');
            })
            ->with('student')
            ->orderBy('id')
            ->get();

        for ($date = $rangeStart->copy(); $date->lte($rangeEnd); $date->addDay()) {
            $weekday = $date->locale('id')->dayName;

            foreach ($schedules as $schedule) {
                $isScheduled = $schedule->duty_date
                    ? $schedule->duty_date->format('Y-m-d') === $date->format('Y-m-d')
                    : $schedule->day === $weekday;

                if (! $isScheduled) {
                    continue;
                }

                if ($schedule->student_id && isset($executionKeys[$schedule->student_id.'|'.$date->format('Y-m-d')])) {
                    continue;
                }

                if (! $matchesStudent($schedule->student, $schedule->members)) {
                    continue;
                }

                $rows[] = (object) [
                    'execution' => null,
                    'dutySchedule' => $schedule,
                    'student' => $schedule->student,
                    'execution_date' => $date->copy(),
                    'type' => $type,
                    'status' => 'Belum Piket',
                    'notes' => $schedule->notes,
                    'duty_task' => $schedule->duty_task,
                ];
            }
        }

        usort($rows, function ($a, $b) {
            $byDate = $b->execution_date <=> $a->execution_date;

            if ($byDate !== 0) {
                return $byDate;
            }

            return strcmp(
                $a->student?->full_name ?? $a->dutySchedule?->members ?? '',
                $b->student?->full_name ?? $b->dutySchedule?->members ?? '',
            );
        });

        $page = max((int) $request->query('page', 1), 1);
        $perPage = 10;

        $rows = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage),
            count($rows),
            $perPage,
            $page,
            ['path' => $request->url()],
        );
        $rows->withQueryString();

        return view('duties.history', [
            'rows' => $rows,
            'type' => $type,
            'selectedDay' => $selectedDay,
            'recapDate' => $recapDate,
            'recapWeekStart' => $recapDate->copy()->startOfWeek(Carbon::MONDAY),
            'recapWeekEnd' => $recapDate->copy()->startOfWeek(Carbon::MONDAY)->addDays(6),
            'recap' => $this->dutyRecap($type, $recapDate, $personalId, $rayonId),
            'rombels' => Student::query()->forRayon($rayonId)->select('rombel')->distinct()->orderBy('rombel')->pluck('rombel'),
            'statuses' => DutyExecution::STATUSES,
        ]);
    }

    public function rayonHistoryExport(Request $request): StreamedResponse
    {
        return $this->exportHistory($request, 'rayon');
    }

    public function toiletHistoryExport(Request $request): StreamedResponse
    {
        return $this->exportHistory($request, 'toilet');
    }

    private function exportHistory(Request $request, string $type): StreamedResponse
    {
        $weekdays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $selectedDay = trim((string) $request->query('day', ''));
        $search = trim((string) $request->query('search', ''));
        $rayonId = $this->currentRayon()->id;

        if (! in_array($selectedDay, $weekdays, true) && $search !== '') {
            $matchedSchedule = DutySchedule::query()
                ->forRayon($rayonId)
                ->where('type', $type)
                ->whereNull('file_path')
                ->where(function ($query) use ($search) {
                    $query->whereHas('student', fn ($query) => $query
                        ->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%"))
                        ->orWhere('members', 'like', "%{$search}%");
                })
                ->orderBy('id')
                ->first();

            $selectedDay = $matchedSchedule
                ? ($matchedSchedule->duty_date?->locale('id')->dayName ?? $matchedSchedule->day ?? '')
                : '';
        }

        $date = in_array($selectedDay, $weekdays, true)
            ? $this->occurrenceDateForDay($selectedDay)
            : $this->selectedDate($request, Carbon::yesterday()->locale('id'));

        $weekday = $date->locale('id')->dayName;

        $matchesSearch = function ($student, ?string $memberName) use ($search): bool {
            if ($search === '') {
                return true;
            }

            foreach (array_filter([$student?->full_name, $memberName]) as $name) {
                if (stripos($name, $search) !== false) {
                    return true;
                }
            }

            return stripos($student?->nis ?? '', $search) !== false;
        };

        $rows = [];
        $executionKeys = [];

        $executions = DutyExecution::query()
            ->forRayon($rayonId)
            ->where('type', $type)
            ->whereDate('execution_date', $date)
            ->with(['student', 'recordedBy', 'dutySchedule'])
            ->orderBy('id')
            ->get();

        foreach ($executions as $execution) {
            $executionKeys[$execution->siswa_id] = true;

            if (! $matchesSearch($execution->student, null)) {
                continue;
            }

            $rows[] = [
                $date->format('Y-m-d'),
                $execution->student?->full_name ?? '-',
                $execution->student?->nis ?? '-',
                $execution->student?->class_level ?? '-',
                $execution->student?->major ?? '-',
                $execution->student?->rombel ?? '-',
                ucfirst($type),
                $execution->status,
                $execution->dutySchedule?->duty_task ?? ($execution->dutySchedule?->notes ?? $execution->notes ?? ''),
                $execution->recordedBy?->name ?? '',
            ];
        }

        $schedules = DutySchedule::query()
            ->forRayon($rayonId)
            ->where('type', $type)
            ->whereNull('file_path')
            ->where(function ($query) use ($date, $weekday) {
                $query->whereDate('duty_date', $date)
                    ->orWhere(fn ($query) => $query->whereNull('duty_date')->where('day', $weekday));
            })
            ->with('student')
            ->orderBy('id')
            ->get();

        foreach ($schedules as $schedule) {
            if ($schedule->student_id && isset($executionKeys[$schedule->student_id])) {
                continue;
            }

            if (! $matchesSearch($schedule->student, $schedule->members)) {
                continue;
            }

            $rows[] = [
                $date->format('Y-m-d'),
                $schedule->student?->full_name ?? $schedule->members ?? '-',
                $schedule->student?->nis ?? '-',
                $schedule->student?->class_level ?? '-',
                $schedule->student?->major ?? '-',
                $schedule->student?->rombel ?? $schedule->rombel ?? '-',
                ucfirst($type),
                'Belum Piket',
                $schedule->duty_task ?? ($schedule->notes ?? ''),
                '',
            ];
        }

        $content = XlsxWriter::content(
            ['Tanggal', 'Nama Siswa', 'NIS', 'Kelas', 'Jurusan', 'Rombel', 'Jenis Piket', 'Status Pelaksanaan', 'Tugas Piket', 'Diinput Oleh'],
            $rows,
        );

        return response()->streamDownload(function () use ($content) {
            fwrite(fopen('php://output', 'w'), $content);
        }, 'riwayat-piket-'.$type.'-'.$date->format('Y-m-d').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function selectedDate(Request $request, ?Carbon $default = null): Carbon
    {
        $rawDate = trim((string) $request->query('date', ''));

        if ($rawDate === '') {
            return $default ?? Carbon::today()->locale('id');
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $rawDate)->startOfDay()->locale('id');
        } catch (\Throwable) {
            return $default ?? Carbon::today()->locale('id');
        }
    }

    private function isValidDateInput(Request $request): bool
    {
        $rawDate = trim((string) $request->query('date', ''));

        if ($rawDate === '') {
            return true;
        }

        try {
            Carbon::createFromFormat('Y-m-d', $rawDate);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function dutyRecap(string $type, Carbon $date, ?int $studentId = null, ?int $rayonId = null): array
    {
        $weekStart = $date->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6);

        $scheduledStudentIds = DutySchedule::query()
            ->when($rayonId !== null, fn ($query) => $query->forRayon($rayonId))
            ->where('type', $type)
            ->whereNull('file_path')
            ->whereNotNull('student_id')
            ->when($studentId !== null, fn ($query) => $query->where('student_id', $studentId))
            ->where(function ($query) use ($weekStart, $weekEnd) {
                $query->whereDate('duty_date', '>=', $weekStart)
                    ->whereDate('duty_date', '<=', $weekEnd)
                    ->orWhere(fn ($query) => $query->whereNull('duty_date')->whereIn('day', ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat']));
            })
            ->distinct()
            ->pluck('student_id')
            ->unique();

        $counts = DutyExecution::query()
            ->when($rayonId !== null, fn ($query) => $query->forRayon($rayonId))
            ->where('type', $type)
            ->forWeek($date)
            ->whereIn('siswa_id', $scheduledStudentIds)
            ->select('status')
            ->selectRaw('COUNT(DISTINCT siswa_id) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $sudah = (int) ($counts['Sudah Piket'] ?? 0);
        $izin = (int) ($counts['Izin'] ?? 0);

        return [
            'total' => $scheduledStudentIds->count(),
            'Sudah Piket' => $sudah,
            'Belum Piket' => max($scheduledStudentIds->count() - $sudah - $izin, 0),
            'Izin' => $izin,
        ];
    }

    public function create(Request $request): View
    {
        $defaultType = in_array($request->query('type'), ['rayon', 'toilet'], true)
            ? $request->query('type')
            : 'rayon';

        return view('duties.create', compact('defaultType'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:rayon,toilet'],
            'day' => ['nullable', 'in:Senin,Selasa,Rabu,Kamis,Jumat'],
            'duty_date' => ['nullable', 'date'],
            'rombel' => ['required', 'string', 'max:50'],
            'members' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'duty_task' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'task' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'tugas_piket' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['duty_task'] = $this->resolveDutyTask($data);
        unset($data['task'], $data['tugas_piket']);

        if (empty($data['day'])) {
            $data['day'] = ! empty($data['duty_date'])
                ? Carbon::parse($data['duty_date'])->locale('id')->dayName
                : Carbon::today()->locale('id')->dayName;
        }

        $data['is_active'] = $request->boolean('is_active');
        $data['rayon_id'] = $this->currentRayon()->id;
        $duty = DutySchedule::create($data);

        return $this->redirectWithDate($request, $duty->type, $this->scheduleRedirectDate($duty))->with('success', 'Jadwal piket berhasil ditambahkan.');
    }

    public function uploadToilet(Request $request): RedirectResponse
    {
        return $this->uploadQuickFile($request, 'toilet');
    }

    public function uploadRayon(Request $request): RedirectResponse
    {
        return $this->uploadQuickFile($request, 'rayon');
    }

    public function storeToiletStudent(Request $request): RedirectResponse
    {
        return $this->storeStudentDuty($request, 'toilet');
    }

    public function storeRayonStudent(Request $request): RedirectResponse
    {
        return $this->storeStudentDuty($request, 'rayon');
    }

    public function download(Request $request, DutySchedule $duty): StreamedResponse
    {
        abort_unless($request->user()->can('view', $duty), 404);

        abort_unless($duty->file_path && Storage::disk('local')->exists($duty->file_path), 404);

        return Storage::disk('local')->download($duty->file_path, $duty->file_name);
    }

    public function edit(DutySchedule $duty): View
    {
        abort_unless(auth()->user()->can('update', $duty), 404);

        $rawDate = trim((string) request()->query('execution_date', ''));

        try {
            $executionDate = $rawDate !== ''
                ? Carbon::createFromFormat('Y-m-d', $rawDate)->startOfDay()->locale('id')
                : ($duty->duty_date ?? $this->occurrenceDateForDay($duty->day));
        } catch (\Throwable) {
            $executionDate = $duty->duty_date ?? $this->occurrenceDateForDay($duty->day);
        }

        $execution = $duty->executions()
            ->whereDate('execution_date', $executionDate)
            ->first();

        return view('duties.edit', compact('duty', 'execution', 'executionDate'));
    }

    public function update(Request $request, DutySchedule $duty): RedirectResponse
    {
        abort_unless($request->user()->can('update', $duty), 404);

        if ($duty->file_path === null || $request->filled('student_id')) {
            return $this->updateStudentDuty($request, $duty);
        }

        $data = $request->validate([
            'type' => ['required', 'in:rayon,toilet'],
            'day' => ['nullable', 'in:Senin,Selasa,Rabu,Kamis,Jumat'],
            'duty_date' => ['nullable', 'date'],
            'rombel' => ['required', 'string', 'max:50'],
            'members' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'duty_task' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'task' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'tugas_piket' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['duty_task'] = $this->resolveDutyTask($data, $duty->duty_task);
        unset($data['task'], $data['tugas_piket']);

        if (empty($data['day'])) {
            $data['day'] = ! empty($data['duty_date'])
                ? Carbon::parse($data['duty_date'])->locale('id')->dayName
                : $duty->day;
        }

        $data['is_active'] = $request->boolean('is_active');
        $duty->update($data);

        return $this->redirectWithDate($request, $duty->type, $this->scheduleRedirectDate($duty))->with('success', 'Jadwal piket berhasil diperbarui.');
    }

    private function updateStudentDuty(Request $request, DutySchedule $duty): RedirectResponse
    {
        $rayonId = $this->currentRayon()->id;

        $data = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('rayon_id', $rayonId)],
            'day' => ['required', 'in:Senin,Selasa,Rabu,Kamis,Jumat'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'duty_task' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'task' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'tugas_piket' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'is_active' => ['nullable', 'boolean'],
            'execution_status' => ['nullable', Rule::in(DutyExecution::STATUSES)],
            'execution_date' => ['nullable', 'date'],
            'execution_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $dutyTask = $this->resolveDutyTask($data, $duty->duty_task ?: (in_array($duty->notes, DutySchedule::TASKS, true) ? $duty->notes : null));
        // The student edit form no longer submits a notes field; only
        // overwrite the legacy note when the request actually sends one.
        $legacyNotes = ! $request->exists('notes')
            ? $duty->notes
            : (isset($data['notes']) && ! in_array($data['notes'], DutySchedule::TASKS, true) ? $data['notes'] : null);

        $student = Student::query()->forRayon($rayonId)->findOrFail($data['student_id']);

        $redirectDate = $this->occurrenceDateForDay($data['day'])->format('Y-m-d');

        DB::transaction(function () use ($duty, $data, $dutyTask, $legacyNotes, $student, $request, $rayonId, &$redirectDate) {
            $duty->update([
                'student_id' => $student->id,
                'day' => $data['day'],
                'rombel' => $student->rombel,
                'members' => $student->full_name,
                'duty_task' => $dutyTask,
                'notes' => $legacyNotes,
                'is_active' => $request->boolean('is_active'),
            ]);

            if (! empty($data['execution_status'])) {
                $executionDate = ! empty($data['execution_date'])
                    ? Carbon::parse($data['execution_date'])->format('Y-m-d')
                    : $redirectDate;

                $redirectDate = $executionDate;

                $execution = DutyExecution::query()
                    ->forRayon($rayonId)
                    ->where('siswa_id', $student->id)
                    ->where('type', $duty->type)
                    ->whereDate('execution_date', $executionDate)
                    ->first();

                if ($execution) {
                    $execution->update([
                        'duty_schedule_id' => $duty->id,
                        'status' => $data['execution_status'],
                        'notes' => $data['execution_notes'] ?? null,
                        'recorded_by' => $request->user()->id,
                    ]);
                } else {
                    DutyExecution::create([
                        'siswa_id' => $student->id,
                        'duty_schedule_id' => $duty->id,
                        'type' => $duty->type,
                        'execution_date' => $executionDate,
                        'status' => $data['execution_status'],
                        'notes' => $data['execution_notes'] ?? null,
                        'recorded_by' => $request->user()->id,
                    ]);
                }
            }
        });

        return $this->redirectWithDate($request, $duty->type, $redirectDate)->with('success', 'Data siswa piket berhasil diperbarui.');
    }

    public function destroy(Request $request, DutySchedule $duty): RedirectResponse
    {
        abort_unless($request->user()->can('delete', $duty), 404);

        $type = $duty->type;

        if ($duty->file_path) {
            Storage::disk('local')->delete($duty->file_path);
        }

        $duty->delete();

        return $this->redirectWithDate($request, $type, $this->scheduleRedirectDate($duty))->with('success', 'Jadwal piket berhasil dihapus.');
    }

    private function uploadQuickFile(Request $request, string $type): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,ods,pdf,doc,docx', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:255'],
            'rombel' => ['nullable', 'string', 'max:50'],
        ]);

        $file = $request->file('file');
        $today = Carbon::today();
        $isRayon = $type === 'rayon';
        $defaultTitle = $isRayon ? 'Jadwal Piket Rayon' : 'Jadwal Piket Toilet';

        DutySchedule::create([
            'rayon_id' => $this->currentRayon()->id,
            'type' => $type,
            'day' => $today->locale('id')->dayName,
            'duty_date' => $today,
            'rombel' => $data['rombel'] ?? 'Semua Rombel',
            'members' => $data['notes'] ?? $defaultTitle,
            'notes' => $data['notes'] ?? null,
            'file_path' => $file->store('duties', 'local'),
            'file_name' => $file->getClientOriginalName(),
            'is_active' => true,
        ]);

        return to_route($this->redirectRouteFor($request, $type))->with('success', 'File piket '.$type.' berhasil diunggah.');
    }

    private function storeStudentDuty(Request $request, string $type): RedirectResponse
    {
        $rayonId = $this->currentRayon()->id;

        $data = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('rayon_id', $rayonId)],
            'day' => ['required', 'in:Senin,Selasa,Rabu,Kamis,Jumat'],
            'execution_status' => ['nullable', Rule::in(DutyExecution::STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'duty_task' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'task' => ['nullable', Rule::in(DutySchedule::TASKS)],
            'tugas_piket' => ['nullable', Rule::in(DutySchedule::TASKS)],
        ]);

        $student = Student::query()->forRayon($rayonId)->findOrFail($data['student_id']);

        $duty = DutySchedule::create([
            'rayon_id' => $rayonId,
            'student_id' => $student->id,
            'type' => $type,
            'day' => $data['day'],
            'duty_date' => null,
            'rombel' => $student->rombel,
            'members' => $student->full_name,
            'notes' => isset($data['notes']) && ! in_array($data['notes'], DutySchedule::TASKS, true) ? $data['notes'] : null,
            'duty_task' => $this->resolveDutyTask($data),
            'is_active' => true,
        ]);

        $date = $this->occurrenceDateForDay($data['day'])->format('Y-m-d');

        if (! empty($data['execution_status'])) {
            DutyExecution::create([
                'siswa_id' => $student->id,
                'duty_schedule_id' => $duty->id,
                'type' => $type,
                'execution_date' => $date,
                'status' => $data['execution_status'],
                'notes' => isset($data['notes']) && ! in_array($data['notes'], DutySchedule::TASKS, true) ? $data['notes'] : null,
                'recorded_by' => $request->user()->id,
            ]);
        }

        return $this->redirectWithDate($request, $type, $date)->with('success', 'Data siswa piket berhasil ditambahkan.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveDutyTask(array $data, ?string $fallback = null): ?string
    {
        foreach (['duty_task', 'task', 'tugas_piket'] as $key) {
            if (! empty($data[$key]) && in_array($data[$key], DutySchedule::TASKS, true)) {
                return $data[$key];
            }
        }

        if (isset($data['notes']) && in_array($data['notes'], DutySchedule::TASKS, true)) {
            return $data['notes'];
        }

        return $fallback;
    }

    private function currentRayon(): Rayon
    {
        $rayon = app(CurrentRayon::class)->get();

        abort_if($rayon === null, 403, 'Rayon aktif tidak tersedia untuk akun Anda. Hubungi pengelola teknis.');

        return $rayon;
    }

    private function occurrenceDateForDay(string $day): Carbon
    {
        $offsets = [
            'Senin' => 0,
            'Selasa' => 1,
            'Rabu' => 2,
            'Kamis' => 3,
            'Jumat' => 4,
        ];

        return Carbon::today()->locale('id')
            ->startOfWeek(Carbon::MONDAY)
            ->addDays($offsets[$day] ?? 0);
    }

    private function scheduleRedirectDate(DutySchedule $duty): string
    {
        return $duty->duty_date
            ? $duty->duty_date->format('Y-m-d')
            : $this->occurrenceDateForDay($duty->day)->format('Y-m-d');
    }

    private function redirectWithDate(Request $request, string $type, string $date): RedirectResponse
    {
        return to_route($this->redirectRouteFor($request, $type), ['date' => $date]);
    }

    private function redirectRouteFor(Request $request, string $type): string
    {
        if ($request->input('redirect_to') === 'duties.index') {
            return 'duties.index';
        }

        return $type === 'toilet' ? 'duties.toilet' : 'duties.rayon';
    }
}
