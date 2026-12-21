<?php

namespace App\Policies;

use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\Kbm\JurnalMengajar;
use App\Models\User;
use App\Services\WaliKelas\WaliKelasScopeService;
use Illuminate\Auth\Access\Response;

class JurnalMengajarPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        return ($this->isAdminUnit($user) || $this->isGuruPengajar($user))
            ? Response::allow()
            : Response::deny('Akses ditolak. Fitur Jurnal Mengajar KBM khusus Admin SD, Wali Kelas SD, atau Guru Mapel SD.');
    }

    public function view(User $user, JurnalMengajar $jurnal): Response
    {
        if ($this->isAdminUnit($user)) {
            return $this->allowIfAdminUnit($user, $jurnal, 'Jurnal mengajar ini berada di luar cakupan unit sekolah Anda.');
        }

        if ($this->isWaliKelas($user)) {
            return $this->checkScope(
                fn (WaliKelasScopeService $scope) => $scope->authorizeKelasIdForUser(
                    $user,
                    (int) $jurnal->akademik_master_kelas_id,
                    'Anda tidak memiliki akses untuk melihat jurnal mengajar kelas ini.'
                )
            );
        }

        if ($this->isGuruMapelSd($user)) {
            return $this->ownsJournal($user, $jurnal)
                ? Response::allow()
                : Response::deny('Anda hanya dapat melihat jurnal mengajar milik Anda sendiri.');
        }

        return Response::deny('Akses ditolak.');
    }

    public function create(User $user, int|Kelas|null $kelas = null): Response
    {
        if ($kelas instanceof Kelas) {
            $resolvedKelas = $kelas;
            $kelasId = (int) $kelas->id;
        } else {
            $kelasId = is_int($kelas) && $kelas > 0 ? $kelas : null;
            $resolvedKelas = null;
        }

        if ($this->isAdminUnit($user)) {
            if ($kelasId === null && $resolvedKelas === null) {
                return Response::allow();
            }

            $targetKelas = $resolvedKelas ?? Kelas::query()
                ->select(['id', 'akademik_master_sekolah_id', 'jenjang_kelas'])
                ->find($kelasId);
            if (! $targetKelas instanceof Kelas) {
                return Response::deny('Kelas tidak ditemukan.');
            }

            return $this->allowIfAdminUnit($user, $targetKelas, 'Kelas ini berada di luar cakupan unit sekolah Anda.');
        }

        if ($this->isWaliKelas($user)) {
            if ($kelasId === null && $resolvedKelas === null) {
                return Response::allow();
            }

            $targetKelas = $resolvedKelas ?? Kelas::query()
                ->select(['id', 'jenjang_kelas'])
                ->find($kelasId);
            if (! $targetKelas instanceof Kelas || strtoupper(trim((string) $targetKelas->jenjang_kelas)) !== JurnalMengajar::TARGET_UNIT) {
                return Response::deny('Jurnal Mengajar KBM saat ini khusus jenjang SD.');
            }

            return $this->checkScope(
                fn (WaliKelasScopeService $scope) => $scope->authorizeKelasIdForUser(
                    $user,
                    (int) $targetKelas->id,
                    'Anda tidak memiliki akses mengisi jurnal mengajar untuk kelas ini.'
                )
            );
        }

        if ($this->isGuruMapelSd($user)) {
            if ($kelasId === null && $resolvedKelas === null) {
                return Response::allow();
            }

            $targetKelas = $resolvedKelas ?? Kelas::query()
                ->select(['id', 'jenjang_kelas'])
                ->find($kelasId);
            if (! $targetKelas instanceof Kelas || strtoupper(trim((string) $targetKelas->jenjang_kelas)) !== JurnalMengajar::TARGET_UNIT) {
                return Response::deny('Guru Mapel SD hanya dapat mengisi jurnal untuk kelas jenjang SD.');
            }

            return Response::allow();
        }

        return Response::deny('Akses ditolak.');
    }

    public function update(User $user, JurnalMengajar $jurnal): Response
    {
        if ($this->isAdminUnit($user)) {
            return $this->allowIfAdminUnit($user, $jurnal, 'Perubahan jurnal mengajar hanya diizinkan pada unit sekolah Anda.');
        }

        if ($this->isWaliKelas($user)) {
            return $this->checkScope(
                fn (WaliKelasScopeService $scope) => $scope->authorizeKelasIdForUser(
                    $user,
                    (int) $jurnal->akademik_master_kelas_id,
                    'Anda hanya dapat mengubah jurnal mengajar pada kelas binaan SD Anda.'
                )
            );
        }

        if ($this->isGuruMapelSd($user)) {
            return $this->ownsJournal($user, $jurnal)
                ? Response::allow()
                : Response::deny('Anda hanya dapat mengubah jurnal mengajar yang Anda isi.');
        }

        return Response::deny('Akses ditolak.');
    }

    public function delete(User $user, JurnalMengajar $jurnal): Response
    {
        if ($this->isAdminUnit($user)) {
            return $this->allowIfAdminUnit($user, $jurnal, 'Penghapusan jurnal mengajar hanya diizinkan pada unit sekolah Anda.');
        }

        if ($this->isWaliKelas($user)) {
            $scopeResponse = $this->checkScope(
                fn (WaliKelasScopeService $scope) => $scope->authorizeKelasIdForUser(
                    $user,
                    (int) $jurnal->akademik_master_kelas_id,
                    'Anda hanya dapat menghapus jurnal pada kelas binaan SD Anda.'
                )
            );
            if (! $scopeResponse->allowed()) {
                return $scopeResponse;
            }

            return $this->ownsJournal($user, $jurnal)
                ? Response::allow()
                : Response::deny('Jurnal milik guru mapel lain hanya dapat dihapus oleh guru bersangkutan atau Admin.');
        }

        if ($this->isGuruMapelSd($user)) {
            return $this->ownsJournal($user, $jurnal)
                ? Response::allow()
                : Response::deny('Anda hanya dapat menghapus jurnal mengajar yang Anda isi.');
        }

        return Response::deny('Akses ditolak.');
    }

    private function ownsJournal(User $user, JurnalMengajar $jurnal): bool
    {
        $nipy = trim((string) ($user->no_induk ?? ''));
        if ($nipy !== '' && (trim((string) $jurnal->pengajar_nipy) === $nipy || trim((string) $jurnal->guru_jadwal_nipy) === $nipy)) {
            return true;
        }

        return (int) $jurnal->created_by === (int) $user->id;
    }
}
