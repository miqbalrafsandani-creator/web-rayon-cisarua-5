<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class RayonGroup extends Model
{
    public function rayons(): HasMany
    {
        return $this->hasMany(Rayon::class);
    }
}
