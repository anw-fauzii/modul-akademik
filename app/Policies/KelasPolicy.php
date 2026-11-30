<?php

namespace App\Policies;

use App\Models\Admin\DataMaster\Kelas;
use App\Models\User;
use App\Services\WaliKelas\WaliKelasScopeService;
use Illuminate\Auth\Access\Response;

class KelasPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        return ($this->isAdminUnit($user) || $this->isGuruPengajar($user) || $this->isGuruT2q($user))
            ? Response::allow()
            : Response::deny('Akses ditolak. Fitur ini khusus Super Admin, Admin Unit, Wali Kelas, Guru Mapel SD, atau Guru T2Q.');
    }

    public function view(User $user, Kelas $kelas): Response
    {
        if ($this->isAdminUnit($user)) {
            return $this->allowIfAdminUnit($user, $kelas, 'Kelas ini berada di luar cakupan unit sekolah Anda.');
        }

        if (! $this->isWaliKelas($user)) {
            return Response::deny('Akses ditolak.');
        }

        return $this->checkScope(
            fn (WaliKelasScopeService $scope) => $scope->authorizeKelasIdForUser(
                $user,
                (int) $kelas->id,
                'Anda tidak memiliki akses untuk melihat kelas ini pada Tahun Ajaran aktif.'
            )
        );
    }

    public function viewT2qStatistik(User $user, Kelas $kelas): Response
    {
        if (! $this->isWaliKelas($user)) {
            return Response::deny('Akses ditolak.');
        }

        $allowed = $this->scopeService()
            ->getAllAssignedClassesForUser($user)
            ->contains('id', (int) $kelas->id);

        return $allowed
            ? Response::allow()
            : Response::deny('Anda tidak memiliki akses statistik T2Q untuk kelas tersebut.');
    }

    public function create(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Penambahan data kelas khusus Super Admin atau Admin Unit.');
    }

    public function update(User $user, Kelas $kelas): Response
    {
        return $this->allowIfAdminUnit($user, $kelas, 'Perubahan data kelas hanya diizinkan pada unit sekolah Anda.');
    }

    public function delete(User $user, Kelas $kelas): Response
    {
        return $this->allowIfAdminUnit($user, $kelas, 'Penghapusan data kelas hanya diizinkan pada unit sekolah Anda.');
    }
}
