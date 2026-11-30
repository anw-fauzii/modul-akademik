<?php

namespace App\Policies;

use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\User;
use App\Services\WaliKelas\WaliKelasEkstrakurikulerService;
use Illuminate\Auth\Access\Response;

/**
 * Policy Ekstrakurikuler:
 * - Super Admin memiliki akses penuh CRUD Master Ekstrakurikuler dan Penilaian (via BasePolicy::before).
 * - Guru / Wali Kelas dapat mengakses halaman Penilaian Ekstrakurikuler dan menginput nilai
 *   untuk ekstrakurikuler yang dibimbingnya (karyawan_nipy === user->no_induk) pada Tahun Ajaran aktif.
 */
class EkstrakurikulerPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Akses pengelolaan master ekstrakurikuler khusus Super Admin atau Admin Unit.');
    }

    public function view(User $user, Ekstrakurikuler $ekstrakurikuler): Response
    {
        return $this->allowIfAdminUnit($user, $ekstrakurikuler, 'Master ekstrakurikuler ini berada di luar jenjang unit Anda.');
    }

    public function create(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Penambahan master ekstrakurikuler khusus Super Admin atau Admin Unit.');
    }

    public function update(User $user, Ekstrakurikuler $ekstrakurikuler): Response
    {
        return $this->allowIfAdminUnit($user, $ekstrakurikuler, 'Pembaruan master ekstrakurikuler ini berada di luar jenjang unit Anda.');
    }

    public function delete(User $user, Ekstrakurikuler $ekstrakurikuler): Response
    {
        return $this->allowIfAdminUnit($user, $ekstrakurikuler, 'Penghapusan master ekstrakurikuler ini berada di luar jenjang unit Anda.');
    }

    public function viewPenilaian(User $user): Response
    {
        return ($this->isGuruPengajar($user) || $this->isGuruT2q($user))
            ? Response::allow()
            : Response::deny('Akses ditolak. Fitur ini khusus Super Admin, Wali Kelas, Guru Mapel SD, atau Guru T2Q.');
    }

    public function inputNilai(User $user, Ekstrakurikuler $ekstrakurikuler): Response
    {
        $isPengajar = $this->isGuruPengajar($user);
        $isT2q = $this->isGuruT2q($user);

        if (! $isPengajar && ! $isT2q) {
            return Response::deny('Akses ditolak.');
        }

        if ($isT2q && ! $isPengajar && $ekstrakurikuler->isWajib()) {
            return Response::deny('Guru T2Q hanya dapat menilai Ekstrakurikuler Pilihan.');
        }

        return $this->checkScope(static function () use ($user, $ekstrakurikuler): void {
            app(WaliKelasEkstrakurikulerService::class)->authorizeEkstrakurikulerForUser($user, $ekstrakurikuler);
        });
    }
}
