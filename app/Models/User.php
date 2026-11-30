<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\UserUnitScope;
use App\Models\Concerns\HasSqidRouteKey;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'no_induk', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, HasSqidRouteKey, Notifiable;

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

    public function logoutFromSSOServer()
    {
        $accessToken = session()->get('access_token');

        if (! $accessToken) {
            return false;
        }

        try {
            Http::timeout(5)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer '.$accessToken,
                ])->post(config('auth.host').'/api/logmeout');

            return true;
        } catch (\Exception $e) {
            Log::error('Gagal mencabut token di Server SSO: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Relasi ke profil kepegawaian karyawan.
     */
    public function karyawan(): HasOne
    {
        return $this->hasOne(Karyawan::class, 'nipy', 'no_induk');
    }

    public function unitScopes(): HasMany
    {
        return $this->hasMany(UserUnitScope::class, 'user_id');
    }

    public function scopedSekolahs(): BelongsToMany
    {
        return $this->belongsToMany(Sekolah::class, 'akademik_user_unit_scopes', 'user_id', 'akademik_master_sekolah_id')
            ->withPivot('is_default')
            ->withTimestamps();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super admin');
    }

    public function isAdminUnit(): bool
    {
        return ! $this->isSuperAdmin() && $this->hasRole('admin unit');
    }

    public function hasAdminPortalAccess(): bool
    {
        return $this->hasAnyRole(['super admin', 'admin unit']);
    }
}
