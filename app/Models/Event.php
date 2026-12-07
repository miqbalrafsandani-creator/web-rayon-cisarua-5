<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['rayon_id', 'title', 'location', 'description', 'starts_at', 'ends_at', 'banner_path', 'attachment_path', 'attachment_name', 'created_by', 'is_published'])]
class Event extends Model
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_published' => 'boolean',
        ];
    }

    public function rayon(): BelongsTo
    {
        return $this->belongsTo(Rayon::class);
    }

    public function scopeForRayon(Builder $query, int|Rayon $rayon): Builder
    {
        return $query->where('rayon_id', $rayon instanceof Rayon ? $rayon->id : $rayon);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function downloads(): MorphMany
    {
        return $this->morphMany(Download::class, 'downloadable');
    }
}
