<?php

namespace App\Http\Controllers;

use App\Models\DutyExecution;
use App\Models\DutySchedule;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DutyExecutionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'duty_schedule_id' => ['required', 'integer', 'exists:duty_schedules,id'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'execution_date' => ['required', 'date'],
            'status' => ['required', Rule::in(DutyExecution::STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'redirect_to' => ['nullable', 'in:history'],
        ]);

        $schedule = DutySchedule::findOrFail($data['duty_schedule_id']);

        $studentId = $schedule->student_id ?? ($data['student_id'] ?? null);

        if ($studentId === null) {
            return back()->withErrors(['status' => 'Pilih nama siswa terlebih dahulu untuk menandai pelaksanaan piket.']);
        }

        if ($schedule->student_id === null) {
            $student = Student::findOrFail($studentId);
            $schedule->update([
                'student_id' => $student->id,
                'members' => $student->full_name,
                'rombel' => $student->rombel,
            ]);
        }

        $date = Carbon::parse($data['execution_date'])->format('Y-m-d');

        $this->upsertExecution($schedule, $studentId, $date, $data['status'], $data['notes'] ?? null);

        if (($data['redirect_to'] ?? null) === 'history') {
            return to_route($schedule->type === 'toilet' ? 'duties.toilet.history' : 'duties.rayon.history', ['date' => $date])
                ->with('success', 'Status pelaksanaan piket berhasil diperbarui.');
        }

        return to_route($schedule->type === 'toilet' ? 'duties.toilet' : 'duties.rayon', ['date' => $date])
            ->with('success', 'Status pelaksanaan piket berhasil diperbarui.');
    }

    public function storeByStudent(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'type' => ['required', 'in:rayon,toilet'],
            'execution_date' => ['required', 'date'],
            'status' => ['required', Rule::in(DutyExecution::STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $date = Carbon::parse($data['execution_date'])->format('Y-m-d');
        $weekday = Carbon::parse($data['execution_date'])->locale('id')->dayName;

        $schedule = DutySchedule::query()
            ->where('student_id', $data['student_id'])
            ->where('type', $data['type'])
            ->whereNull('file_path')
            ->where(function ($query) use ($date, $weekday) {
                $query->whereDate('duty_date', $date)
                    ->orWhere(fn ($query) => $query->whereNull('duty_date')->where('day', $weekday));
            })
            ->first();

        if (! $schedule) {
            return back()->withErrors(['status' => 'Siswa tidak terjadwal piket pada tanggal tersebut.']);
        }

        $this->upsertExecution($schedule, (int) $data['student_id'], $date, $data['status'], $data['notes'] ?? null);

        return to_route($data['type'] === 'toilet' ? 'duties.toilet' : 'duties.rayon', ['date' => $date])
            ->with('success', 'Status pelaksanaan piket berhasil diperbarui.');
    }

    private function upsertExecution(DutySchedule $schedule, int $studentId, string $date, string $status, ?string $notes): void
    {
        $execution = DutyExecution::query()
            ->where('siswa_id', $studentId)
            ->where('type', $schedule->type)
            ->whereDate('execution_date', $date)
            ->first();

        if ($execution) {
            $execution->update([
                'duty_schedule_id' => $schedule->id,
                'status' => $status,
                'notes' => $notes,
                'recorded_by' => auth()->id(),
            ]);

            return;
        }

        DutyExecution::create([
            'siswa_id' => $studentId,
            'duty_schedule_id' => $schedule->id,
            'type' => $schedule->type,
            'execution_date' => $date,
            'status' => $status,
            'notes' => $notes,
            'recorded_by' => auth()->id(),
        ]);
    }

    public function markAll(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:rayon,toilet'],
            'execution_date' => ['required', 'date'],
        ]);

        $date = Carbon::parse($data['execution_date'])->format('Y-m-d');
        $weekday = Carbon::parse($data['execution_date'])->locale('id')->dayName;

        $schedules = DutySchedule::query()
            ->where('type', $data['type'])
            ->whereNull('file_path')
            ->whereNotNull('student_id')
            ->where(function ($query) use ($date, $weekday) {
                $query->whereDate('duty_date', $date)
                    ->orWhere(fn ($query) => $query->whereNull('duty_date')->where('day', $weekday));
            })
            ->get();

        $count = DB::transaction(function () use ($schedules, $date, $request) {
            $studentIds = [];

            foreach ($schedules as $schedule) {
                $studentIds[$schedule->student_id] = true;
                $existing = DutyExecution::query()
                    ->where('siswa_id', $schedule->student_id)
                    ->where('type', $schedule->type)
                    ->whereDate('execution_date', $date)
                    ->first();

                if ($existing) {
                    $existing->update([
                        'duty_schedule_id' => $schedule->id,
                        'status' => 'Sudah Piket',
                        'recorded_by' => $request->user()->id,
                    ]);
                } else {
                    DutyExecution::create([
                        'siswa_id' => $schedule->student_id,
                        'duty_schedule_id' => $schedule->id,
                        'type' => $schedule->type,
                        'execution_date' => $date,
                        'status' => 'Sudah Piket',
                        'notes' => null,
                        'recorded_by' => $request->user()->id,
                    ]);
                }
            }

            return count($studentIds);
        });

        return to_route($data['type'] === 'toilet' ? 'duties.toilet' : 'duties.rayon', ['date' => $date])
            ->with('success', "Berhasil menandai {$count} siswa sebagai Sudah Piket.");
    }

    public function update(Request $request, DutyExecution $execution): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(DutyExecution::STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $execution->update([
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
            'recorded_by' => $request->user()->id,
        ]);

        return to_route($execution->type === 'toilet' ? 'duties.toilet.history' : 'duties.rayon.history', ['date' => $execution->execution_date->format('Y-m-d')])
            ->with('success', 'Riwayat piket berhasil diperbarui.');
    }

    public function destroy(DutyExecution $execution): RedirectResponse
    {
        $date = $execution->execution_date->format('Y-m-d');
        $type = $execution->type;
        $execution->delete();

        return to_route($type === 'toilet' ? 'duties.toilet.history' : 'duties.rayon.history', ['date' => $date])
            ->with('success', 'Riwayat piket berhasil dihapus.');
    }
}
