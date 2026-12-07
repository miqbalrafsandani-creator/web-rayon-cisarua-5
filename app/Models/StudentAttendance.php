<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['siswa_id', 'attendance_date', 'week_start', 'category', 'notes', 'recorded_by'])]
class StudentAttendance extends Model
{
    /**
     * @var array<int, string>
     */
    public const CATEGORIES = ['Hadir', 'Izin', 'Sakit', 'PKL', 'Dispensasi', 'Alfa', 'Libur'];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'week_start' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (StudentAttendance $attendance) {
            if ($attendance->attendance_date) {
                $attendance->week_start = Carbon::parse($attendance->attendance_date)
                    ->startOfWeek(Carbon::MONDAY)
                    ->toDateString();
            }
        });
    }

    public function scopeForWeek(Builder $query, Carbon $date): Builder
    {
        return $query->whereDate('week_start', $date->copy()->startOfWeek(Carbon::MONDAY)->toDateString());
    }

    public function scopeForRayon(Builder $query, int|Rayon $rayon): Builder
    {
        $rayonId = $rayon instanceof Rayon ? $rayon->id : $rayon;

        return $query->whereHas('student', fn (Builder $studentQuery) => $studentQuery->where('students.rayon_id', $rayonId));
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'siswa_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
