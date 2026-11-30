<?php

namespace App\Policies;

use App\Models\Admin\TujuanPembelajaran\TujuanPembelajaran;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TujuanPembelajaranPolicy extends BasePolicy
{
    public function viewAny(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Akses daftar master Tujuan Pembelajaran khusus Super Admin atau Admin Unit.');
    }

    public function view(User $user, TujuanPembelajaran $tujuanPembelajaran): Response
    {
        return $this->allowIfAdminUnit($user, $tujuanPembelajaran, 'Tujuan Pembelajaran ini berada di luar jenjang unit Anda.');
    }

    public function create(User $user): Response
    {
        return $this->allowIfAdminUnit($user, null, 'Penambahan Tujuan Pembelajaran khusus Super Admin atau Admin Unit.');
    }

    public function update(User $user, TujuanPembelajaran $tujuanPembelajaran): Response
    {
        return $this->allowIfAdminUnit($user, $tujuanPembelajaran, 'Perubahan Tujuan Pembelajaran ini berada di luar jenjang unit Anda.');
    }

    public function delete(User $user, TujuanPembelajaran $tujuanPembelajaran): Response
    {
        return $this->allowIfAdminUnit($user, $tujuanPembelajaran, 'Penghapusan Tujuan Pembelajaran ini berada di luar jenjang unit Anda.');
    }

    public function toggleStatus(User $user, TujuanPembelajaran $tujuanPembelajaran): Response
    {
        return $this->allowIfAdminUnit($user, $tujuanPembelajaran, 'Perubahan status Tujuan Pembelajaran ini berada di luar jenjang unit Anda.');
    }
}
