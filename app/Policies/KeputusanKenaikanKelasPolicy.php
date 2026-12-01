<?php

namespace App\Policies;

use App\Models\Admin\DataMaster\Kelas;
use App\Models\User;
use App\Services\WaliKelas\WaliKelasScopeService;
use Illuminate\Auth\Access\Response;

/**
 * Otorisasi pengelolaan Keputusan Kenaikan Kelas / Kelulusan:
 * - Hanya Super Admin, Admin Unit (sesuai unit kelasnya), dan Wali Kelas / Pendamping (sesuai kelas binaan).
 * - Guru Mapel SD dan Guru T2Q tidak diizinkan mengakses.
 */
class KeputusanKenaikanKelasPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        if ($this->isAdminUnit($user) || $this->isWaliKelas($user)) {
            return Response::allow();
        }

        return Response::deny('Akses ditolak. Keputusan Kenaikan Kelas hanya dapat diakses oleh Admin atau Wali Kelas.');
    }

    public function manageKelas(User $user, Kelas $kelas): Response
    {
        if ($this->isAdminUnit($user)) {
            return $this->allowIfAdminUnit(
                $user,
                $kelas,
                'Akses ditolak. Anda hanya dapat mengelola kenaikan kelas pada unit sekolah yang Anda tangani.'
            );
        }

        if ($this->isWaliKelas($user)) {
            return $this->checkScope(
                fn (WaliKelasScopeService $scope) => $scope->authorizeKelasIdForUser(
                    $user,
                    (int) $kelas->id,
                    'Akses ditolak. Anda hanya dapat mengisi keputusan kenaikan kelas untuk kelas binaan Anda.'
                ),
                'Akses ditolak. Anda hanya dapat mengisi keputusan kenaikan kelas untuk kelas binaan Anda.'
            );
        }

        return Response::deny('Akses ditolak. Keputusan Kenaikan Kelas hanya dapat diakses oleh Admin atau Wali Kelas.');
    }
}
