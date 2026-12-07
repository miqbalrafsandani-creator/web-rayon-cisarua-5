<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['rayon_id', 'student_id', 'type', 'day', 'duty_date', 'rombel', 'members', 'notes', 'external_url', 'file_path', 'file_name', 'is_active'])]
class DutySchedule extends Model
{
    protected function casts(): array
    {
        return [
            'duty_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function downloads(): MorphMany
    {
        return $this->morphMany(Download::class, 'downloadable');
    }

    public function rayon(): BelongsTo
    {
        return $this->belongsTo(Rayon::class);
    }

    public function scopeForRayon(Builder $query, int|Rayon $rayon): Builder
    {
        return $query->where('rayon_id', $rayon instanceof Rayon ? $rayon->id : $rayon);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function executions(): HasMany
    {
        return $this->hasMany(DutyExecution::class);
    }
}
