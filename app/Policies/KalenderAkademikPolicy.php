<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Kalender Akademik dapat dilihat (read-only) oleh Admin dan seluruh Guru (Wali Kelas, Guru Mapel SD, Guru T2Q),
 * sedangkan pembuatan, pengubahan, dan penghapusan dibatasi hanya untuk Super Admin dan Admin Unit.
 */
class KalenderAkademikPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        return ($this->isAdminUnit($user) || $this->isGuruPengajar($user) || $this->isGuruT2q($user))
            ? Response::allow()
            : Response::deny('Akses ditolak. Kalender Akademik hanya tersedia untuk Admin dan Guru.');
    }

    public function view(User $user, Model $model): Response
    {
        if ($this->isAdminUnit($user)) {
            return $this->allowIfAdminUnit($user, $model, 'Anda tidak memiliki akses ke agenda kalender unit sekolah lain.');
        }

        return ($this->isGuruPengajar($user) || $this->isGuruT2q($user))
            ? Response::allow()
            : Response::deny('Akses ditolak.');
    }

    public function create(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Penambahan agenda Kalender Akademik hanya untuk Super Admin atau Admin Unit.');
    }

    public function update(User $user, Model $model): Response
    {
        return $this->allowIfAdminUnit($user, $model, 'Perubahan agenda Kalender Akademik dari unit lain tidak diperbolehkan.');
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->allowIfAdminUnit($user, $model, 'Penghapusan agenda Kalender Akademik dari unit lain tidak diperbolehkan.');
    }
}
