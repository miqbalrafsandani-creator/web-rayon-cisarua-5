<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['rayon_id', 'user_id', 'nis', 'full_name', 'class_level', 'rombel', 'major', 'phone'])]
class Student extends Model
{
    public function rayon(): BelongsTo
    {
        return $this->belongsTo(Rayon::class);
    }

    public function scopeForRayon(Builder $query, int|Rayon $rayon): Builder
    {
        return $query->where('rayon_id', $rayon instanceof Rayon ? $rayon->id : $rayon);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): HasOne
    {
        return $this->hasOne(User::class, 'siswa_id');
    }

    public function dutySchedules(): HasMany
    {
        return $this->hasMany(DutySchedule::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(StudentAttendance::class, 'siswa_id');
    }

    public function dutyExecutions(): HasMany
    {
        return $this->hasMany(DutyExecution::class, 'siswa_id');
    }
}
