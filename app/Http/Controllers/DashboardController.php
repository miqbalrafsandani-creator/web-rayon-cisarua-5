<?php

namespace App\Http\Controllers;

use App\Models\DutySchedule;
use App\Models\Event;
use App\Models\Student;
use App\Models\StudentAttendance;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $today = Carbon::today()->locale('id');
        $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY);

        $todayDuties = DutySchedule::query()
            ->where('day', $today->dayName)
            ->where('is_active', true)
            ->with([
                'student',
                'executions' => fn ($query) => $query->whereDate('execution_date', $today),
            ])
            ->get();

        $personalStudent = auth()->user()?->isAdmin() ? null : auth()->user()?->student;

        if ($personalStudent) {
            $todayDuties = $todayDuties->where('student_id', $personalStudent->id)->values();
        }

        $todayPiketBelum = $todayDuties->filter(function ($duty) {
            if ($duty->student_id === null) {
                return false;
            }

            $status = $duty->executions->first()?->status;

            return ! in_array($status, ['Sudah Piket', 'Izin'], true);
        })->values();

        $attendanceTodayCounts = StudentAttendance::query()
            ->whereDate('attendance_date', $today)
            ->select('category')
            ->selectRaw('COUNT(DISTINCT siswa_id) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $attendanceTodayRecorded = StudentAttendance::query()
            ->whereDate('attendance_date', $today)
            ->distinct()
            ->count('siswa_id');

        $attendanceToday = [];

        foreach (['Hadir', 'Izin', 'Sakit', 'PKL', 'Dispensasi', 'Alfa', 'Libur'] as $category) {
            $attendanceToday[$category] = (int) ($attendanceTodayCounts[$category] ?? 0);
        }

        $attendanceToday['Belum Diisi'] = max(Student::count() - $attendanceTodayRecorded, 0);

        $personalDuties = $personalStudent
            ? $todayDuties->where('student_id', $personalStudent->id)->values()
            : collect();

        $personalWeekCounts = $personalStudent
            ? $personalStudent->attendances()
                ->forWeek($today)
                ->select('category')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('category')
                ->pluck('total', 'category')
            : collect();

        return view('dashboard', [
            'totalStudents' => Student::count(),
            'classDistribution' => Student::query()
                ->select('class_level')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('class_level')
                ->orderBy('class_level')
                ->pluck('total', 'class_level'),
            'majorDistribution' => Student::query()
                ->select('major')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('major')
                ->orderBy('major')
                ->pluck('total', 'major'),
            'todayDuties' => $todayDuties,
            'todayPiketBelum' => $todayPiketBelum,
            'attendanceToday' => $attendanceToday,
            'personalStudent' => $personalStudent,
            'personalDuties' => $personalDuties,
            'personalWeekCounts' => $personalWeekCounts,
            'upcomingEvents' => Event::where('is_published', true)
                ->where('starts_at', '>=', now())
                ->orderBy('starts_at')
                ->take(5)
                ->get(),
        ]);
    }
}
