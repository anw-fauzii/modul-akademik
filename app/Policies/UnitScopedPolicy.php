<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Policy untuk modul operasional yang dikelola oleh Super Admin (semua unit via BasePolicy::before)
 * dan Admin Unit (terbatas hanya pada unit sekolah miliknya).
 */
class UnitScopedPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Akses ditolak. Fitur ini khusus Super Admin atau Admin Unit.');
    }

    public function view(User $user, Model $model): Response
    {
        return $this->allowIfAdminUnit($user, $model, 'Anda tidak memiliki akses ke data unit sekolah lain.');
    }

    public function create(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Penambahan data ini khusus Super Admin atau Admin Unit.');
    }

    public function update(User $user, Model $model): Response
    {
        return $this->allowIfAdminUnit($user, $model, 'Perubahan data dari unit sekolah lain tidak diperbolehkan.');
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->allowIfAdminUnit($user, $model, 'Penghapusan data dari unit sekolah lain tidak diperbolehkan.');
    }

    public function toggleStatus(User $user, Model $model): Response
    {
        return $this->allowIfAdminUnit($user, $model, 'Perubahan status data unit sekolah lain tidak diperbolehkan.');
    }
}

