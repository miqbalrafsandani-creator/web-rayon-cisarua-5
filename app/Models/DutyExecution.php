<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['siswa_id', 'duty_schedule_id', 'type', 'execution_date', 'week_start', 'status', 'notes', 'recorded_by'])]
class DutyExecution extends Model
{
    /**
     * @var array<int, string>
     */
    public const STATUSES = ['Sudah Piket', 'Belum Piket', 'Izin'];

    protected function casts(): array
    {
        return [
            'execution_date' => 'date',
            'week_start' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (DutyExecution $execution) {
            if ($execution->execution_date) {
                $execution->week_start = Carbon::parse($execution->execution_date)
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

    public function dutySchedule(): BelongsTo
    {
        return $this->belongsTo(DutySchedule::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
