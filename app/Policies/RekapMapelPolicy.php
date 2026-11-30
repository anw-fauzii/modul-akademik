<?php

namespace App\Policies;

use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\Penilaian\RekapMapel;
use App\Models\User;
use App\Services\WaliKelas\WaliKelasScopeService;
use Illuminate\Auth\Access\Response;

class RekapMapelPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        return ($this->isAdminUnit($user) || $this->isGuruPengajar($user))
            ? Response::allow()
            : Response::deny('Akses ditolak.');
    }

    public function updateDeskripsi(User $user, RekapMapel $rekapMapel, ?int $kelasId = null): Response
    {
        if ($this->isAdminUnit($user)) {
            return $this->allowIfAdminUnit($user, $rekapMapel, 'Data rekap rapor ini berada di luar unit sekolah Anda.');
        }

        if (! $this->isGuruPengajar($user)) {
            return Response::deny('Akses ditolak.');
        }

        return $this->checkScope(function (WaliKelasScopeService $scope) use ($user, $rekapMapel, $kelasId): void {
            $authorized = $scope->authorizeRekapMapelForUser($user, $rekapMapel);

            if ($kelasId !== null && $kelasId > 0 && $kelasId !== (int) $authorized['selectedKelas']->id) {
                abort(403, 'Data rekap rapor tidak sesuai dengan kelas yang dipilih.');
            }
        });
    }

    public function regenerateDeskripsi(User $user, ?int $kelasId = null, ?int $mapelId = null): Response
    {
        if ($this->isAdminUnit($user)) {
            if ($kelasId !== null && $kelasId > 0) {
                $kelas = Kelas::query()
                    ->select(['id', 'akademik_master_sekolah_id', 'jenjang_kelas'])
                    ->find($kelasId);
                if (! $kelas instanceof Kelas) {
                    return Response::deny('Kelas tidak ditemukan.');
                }

                return $this->allowIfAdminUnit($user, $kelas, 'Kelas ini berada di luar unit sekolah Anda.');
            }

            return Response::allow();
        }

        if (! $this->isGuruPengajar($user)) {
            return Response::deny('Akses ditolak.');
        }

        return $this->checkScope(
            fn (WaliKelasScopeService $scope) => $scope->authorizeSdMapelScope($user, $kelasId, $mapelId)
        );
    }
}
