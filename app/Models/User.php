<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['rayon_id', 'name', 'email', 'nis', 'password', 'username', 'siswa_id', 'account_status', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /**
     * @var array<int, string>
     */
    public const ROLES = ['super_admin', 'central_admin', 'admin', 'student'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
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

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'siswa_id');
    }

    public function isAccountActive(): bool
    {
        return ($this->account_status ?? 'Aktif') === 'Aktif';
    }

    public function uploadedSchedules(): HasMany
    {
        return $this->hasMany(Schedule::class, 'uploaded_by');
    }

    public function createdEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'created_by');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isCentralAdmin(): bool
    {
        return $this->role === 'central_admin';
    }

    public function isGlobalOperator(): bool
    {
        return $this->isSuperAdmin() || $this->isCentralAdmin();
    }

    public function hasKnownRole(): bool
    {
        return in_array($this->role, self::ROLES, true);
    }

    public function isRayonAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    /**
     * Pengguna yang boleh mengelola data pada rayon konteksnya:
     * admin rayon pada rayon miliknya, operator global pada rayon aktifnya.
     * Nama ini menandai kemampuan mengelola, bukan cakupan rayonnya;
     * pemeriksaan rayon per-record tetap dilakukan terpisah.
     */
    public function canManageRayon(): bool
    {
        return $this->isRayonAdmin() || $this->isGlobalOperator();
    }

    /**
     * Alias lama untuk pengguna pengelola (admin rayon atau operator global).
     */
    public function isAdmin(): bool
    {
        return $this->canManageRayon();
    }
}
