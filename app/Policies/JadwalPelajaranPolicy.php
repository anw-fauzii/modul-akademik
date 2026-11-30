<?php

namespace App\Policies;

use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Models\User;
use App\Services\WaliKelas\WaliKelasScopeService;
use Illuminate\Auth\Access\Response;

class JadwalPelajaranPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        return ($this->isAdminUnit($user) || $this->isGuruPengajar($user))
            ? Response::allow()
            : Response::deny('Akses ditolak. Fitur ini khusus Super Admin, Admin Unit, Wali Kelas, atau Guru Mapel SD.');
    }

    public function view(User $user, JadwalPelajaran $jadwalPelajaran): Response
    {
        if ($this->isAdminUnit($user)) {
            return $this->allowIfAdminUnit($user, $jadwalPelajaran, 'Jadwal pelajaran ini berada di luar unit sekolah Anda.');
        }

        if ($this->isWaliKelas($user)) {
            return $this->checkScope(
                fn (WaliKelasScopeService $scope) => $scope->authorizeKelasIdForUser(
                    $user,
                    (int) $jadwalPelajaran->akademik_master_kelas_id,
                    'Anda tidak memiliki akses untuk melihat jadwal pelajaran kelas ini.'
                )
            );
        }

        if ($this->isGuruMapelSd($user)) {
            $nipy = trim((string) ($user->no_induk ?? ''));

            return $nipy !== '' && trim((string) $jadwalPelajaran->karyawan_nipy) === $nipy
                ? Response::allow()
                : Response::deny('Anda hanya dapat melihat jadwal mengajar milik Anda sendiri.');
        }

        return Response::deny('Akses ditolak.');
    }

    public function create(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Penambahan jadwal pelajaran khusus Super Admin atau Admin Unit.');
    }

    public function update(User $user, JadwalPelajaran $jadwalPelajaran): Response
    {
        return $this->allowIfAdminUnit($user, $jadwalPelajaran, 'Perubahan jadwal pelajaran hanya diizinkan pada unit sekolah Anda.');
    }

    public function delete(User $user, JadwalPelajaran $jadwalPelajaran): Response
    {
        return $this->allowIfAdminUnit($user, $jadwalPelajaran, 'Penghapusan jadwal pelajaran hanya diizinkan pada unit sekolah Anda.');
    }

    public function toggleStatus(User $user, JadwalPelajaran $jadwalPelajaran): Response
    {
        return $this->allowIfAdminUnit($user, $jadwalPelajaran, 'Perubahan status jadwal pelajaran hanya diizinkan pada unit sekolah Anda.');
    }
}
