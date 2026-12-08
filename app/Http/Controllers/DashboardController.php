<?php

namespace App\Http\Controllers;

use App\Models\DutySchedule;
use App\Models\Event;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Support\CurrentRayon;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $today = Carbon::today()->locale('id');

        $currentRayon = app(CurrentRayon::class)->get();

        abort_if($currentRayon === null, 403, 'Rayon aktif tidak tersedia untuk akun Anda. Hubungi Super Admin.');

        $rayonId = $currentRayon->id;
        $isGlobalDashboard = auth()->user()?->isGlobalOperator() ?? false;

        $todayDuties = DutySchedule::query()
            ->forRayon($rayonId)
            ->where('day', $today->dayName)
            ->where('is_active', true)
            ->with([
                'student',
                'executions' => fn ($query) => $query->whereDate('execution_date', $today),
            ])
            ->get();

        // Siswa pemilik akun dapat tertaut melalui students.user_id
        // (relasi student) atau users.siswa_id (relasi siswa); keduanya
        // menunjuk record Student yang sama sehingga tidak terduplikasi.
        $personalStudent = auth()->user()?->canManageRayon()
            ? null
            : (auth()->user()?->student ?? auth()->user()?->siswa);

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
            ->when(! $isGlobalDashboard, fn ($query) => $query->forRayon($rayonId))
            ->whereDate('attendance_date', $today)
            ->select('category')
            ->selectRaw('COUNT(DISTINCT siswa_id) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $attendanceTodayRecorded = StudentAttendance::query()
            ->when(! $isGlobalDashboard, fn ($query) => $query->forRayon($rayonId))
            ->whereDate('attendance_date', $today)
            ->distinct()
            ->count('siswa_id');

        $attendanceToday = [];

        foreach (['Hadir', 'Izin', 'Sakit', 'PKL', 'Dispensasi', 'Alfa', 'Libur'] as $category) {
            $attendanceToday[$category] = (int) ($attendanceTodayCounts[$category] ?? 0);
        }

        $attendanceToday['Belum Diisi'] = max(Student::query()->when(! $isGlobalDashboard, fn ($query) => $query->forRayon($rayonId))->count() - $attendanceTodayRecorded, 0);

        $personalDuties = $personalStudent
            ? $todayDuties->where('student_id', $personalStudent->id)->values()
            : collect();

        return view('dashboard', [
            'isGlobalDashboard' => $isGlobalDashboard,
            'totalStudents' => Student::query()->when(! $isGlobalDashboard, fn ($query) => $query->forRayon($rayonId))->count(),
            'classDistribution' => Student::query()
                ->when(! $isGlobalDashboard, fn ($query) => $query->forRayon($rayonId))
                ->select('class_level')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('class_level')
                ->orderBy('class_level')
                ->pluck('total', 'class_level'),
            'majorDistribution' => Student::query()
                ->when(! $isGlobalDashboard, fn ($query) => $query->forRayon($rayonId))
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
            'upcomingEvents' => Event::query()
                ->when(! $isGlobalDashboard, fn ($query) => $query->forRayon($rayonId))
                ->where('is_published', true)
                ->where('starts_at', '>=', now())
                ->orderBy('starts_at')
                ->take(5)
                ->get(),
        ]);
    }
}
