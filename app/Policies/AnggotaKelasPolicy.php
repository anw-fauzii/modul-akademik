<?php

namespace App\Policies;

use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\User;
use App\Services\WaliKelas\WaliKelasScopeService;
use Illuminate\Auth\Access\Response;

class AnggotaKelasPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        return ($this->isAdminUnit($user) || $this->isGuruPengajar($user))
            ? Response::allow()
            : Response::deny('Akses ditolak. Fitur ini khusus Super Admin, Admin Unit, Wali Kelas, atau Guru Mapel SD.');
    }

    public function view(User $user, AnggotaKelas $anggotaKelas): Response
    {
        if ($this->isAdminUnit($user)) {
            return $this->allowIfAdminUnit($user, $anggotaKelas, 'Anggota kelas ini berada di luar cakupan unit sekolah Anda.');
        }

        if ($this->isWaliKelas($user)) {
            return $this->checkScope(
                fn (WaliKelasScopeService $scope) => $scope->authorizeAnggotaKelasForUser($user, $anggotaKelas)
            );
        }

        if ($this->isGuruMapelSd($user)) {
            return $this->checkScope(
                fn (WaliKelasScopeService $scope) => $scope->authorizeTaughtSdKelasIdForUser(
                    $user,
                    (int) $anggotaKelas->akademik_master_kelas_id
                )
            );
        }

        return Response::deny('Akses ditolak.');
    }

    public function create(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Penambahan anggota kelas khusus Super Admin atau Admin Unit.');
    }

    public function update(User $user, AnggotaKelas $anggotaKelas): Response
    {
        return $this->allowIfAdminUnit($user, $anggotaKelas, 'Perubahan anggota kelas hanya diizinkan pada unit sekolah Anda.');
    }

    public function delete(User $user, AnggotaKelas $anggotaKelas): Response
    {
        return $this->allowIfAdminUnit($user, $anggotaKelas, 'Penghapusan anggota kelas hanya diizinkan pada unit sekolah Anda.');
    }
}
