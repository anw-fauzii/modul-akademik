<?php

namespace App\Policies;

use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Models\User;
use App\Services\WaliKelas\WaliKelasScopeService;
use Illuminate\Auth\Access\Response;

class PresensiSiswaPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        return ($this->isAdminUnit($user) || $this->isWaliKelas($user))
            ? Response::allow()
            : Response::deny('Akses ditolak. Fitur ini khusus Super Admin, Admin Unit, atau Wali Kelas.');
    }

    public function view(User $user, PresensiSiswa $presensiSiswa): Response
    {
        if ($this->isAdminUnit($user)) {
            return $this->allowIfAdminUnit($user, $presensiSiswa, 'Presensi siswa ini berada di luar cakupan unit sekolah Anda.');
        }

        if (! $this->isWaliKelas($user)) {
            return Response::deny('Akses ditolak.');
        }

        return $this->checkScope(
            fn (WaliKelasScopeService $scope) => $scope->authorizePresensiSiswaForUser($user, $presensiSiswa)
        );
    }

    public function create(User $user, ?int $kelasId = null): Response
    {
        if ($this->isAdminUnit($user)) {
            if ($kelasId !== null && $kelasId > 0) {
                $kelas = Kelas::query()
                    ->select(['id', 'akademik_master_sekolah_id', 'jenjang_kelas'])
                    ->find($kelasId);
                if (! $kelas instanceof Kelas) {
                    return Response::deny('Kelas tidak ditemukan.');
                }

                return $this->allowIfAdminUnit($user, $kelas, 'Kelas ini berada di luar cakupan unit sekolah Anda.');
            }

            return Response::allow();
        }

        if (! $this->isWaliKelas($user)) {
            return Response::deny('Akses ditolak.');
        }

        if ($kelasId !== null && $kelasId > 0) {
            return $this->checkScope(
                fn (WaliKelasScopeService $scope) => $scope->authorizeKelasIdForUser(
                    $user,
                    $kelasId,
                    'Anda tidak memiliki akses untuk mengelola presensi kelas ini pada Tahun Ajaran aktif.'
                )
            );
        }

        return Response::allow();
    }

    public function update(User $user, PresensiSiswa $presensiSiswa): Response
    {
        return $this->view($user, $presensiSiswa);
    }

    public function delete(User $user, PresensiSiswa $presensiSiswa): Response
    {
        return $this->view($user, $presensiSiswa);
    }

    public function bulkDestroy(User $user, ?int $kelasId = null): Response
    {
        return $this->create($user, $kelasId);
    }

    public function syncFingerspot(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Sinkronisasi mesin Fingerspot khusus Super Admin atau Admin Unit.');
    }
}
