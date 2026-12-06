<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['rombel', 'title', 'file_path', 'file_name', 'external_url', 'uploaded_by'])]
class Schedule extends Model
{
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function downloads(): MorphMany
    {
        return $this->morphMany(Download::class, 'downloadable');
    }
}
