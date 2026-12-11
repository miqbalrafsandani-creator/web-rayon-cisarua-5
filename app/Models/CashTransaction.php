<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['rayon_id', 'type', 'amount', 'transaction_date', 'description', 'recorded_by'])]
class CashTransaction extends Model
{
    public const TYPE_INCOME = 'pemasukan';

    public const TYPE_EXPENSE = 'pengeluaran';

    public const TYPES = [self::TYPE_INCOME, self::TYPE_EXPENSE];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'transaction_date' => 'date',
        ];
    }

    public function rayon(): BelongsTo
    {
        return $this->belongsTo(Rayon::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function scopeForRayon(Builder $query, int|Rayon $rayon): Builder
    {
        return $query->where('rayon_id', $rayon instanceof Rayon ? $rayon->id : $rayon);
    }
}
