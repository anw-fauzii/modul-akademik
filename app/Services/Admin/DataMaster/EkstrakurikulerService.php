<?php

namespace App\Services\Admin\DataMaster;

use App\Models\Admin\DataMaster\AnggotaEkstrakurikuler;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\User;
use App\Services\Admin\DataMaster\Concerns\ManagesTahunAjaranMembership;
use App\Services\Admin\UnitScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EkstrakurikulerService
{
    use ManagesTahunAjaranMembership;

    /**
     * Membangun query daftar ekstrakurikuler beserta relasi dan jumlah anggota tanpa N+1.
     *
     * @return Builder<Ekstrakurikuler>
     */
    public function buildIndexQuery(?User $user = null): Builder
    {
        return Ekstrakurikuler::query()
            ->select([
                'id',
                'akademik_master_tahun_ajaran_id',
                'karyawan_nipy',
                'nama_ekstrakurikuler',
                'biaya',
                'unit',
                'sifat',
                'kkm',
                'materi',
            ])
            ->when(
                $user !== null,
                static fn (Builder $query) => app(UnitScopeService::class)->scopeByJenjang($query, $user, 'unit')
            )
            ->withMasterRelations()
            ->withCount([
                'anggotaEkstrakurikuler' => static function (Builder $query) use ($user): void {
                    if ($user !== null) {
                        app(UnitScopeService::class)->scopeByKelasSekolah($query, $user, 'anggotaKelas.kelas');
                    }
                },
            ])
            ->orderBy('unit')
            ->orderBy('nama_ekstrakurikuler')
            ->orderBy('id');
    }

    /**
     * Mengambil semua data ekstrakurikuler beserta relasi tanpa N+1.
     *
     * @return Collection<int, Ekstrakurikuler>
     */
    public function getAll(?User $user = null): Collection
    {
        return $this->buildIndexQuery($user)->get();
    }

    /**
     * Mengambil detail ekstrakurikuler, daftar anggota, statistik gender, dan kandidat anggota kelas aktif.
     *
     * @return array{
     *     ekstrakurikuler: Ekstrakurikuler,
     *     anggotaEkstrakurikuler: Collection<int, AnggotaEkstrakurikuler>,
     *     stats: array{total: int, laki_laki: int, perempuan: int},
     *     kandidatAnggotaKelas: Collection<int, AnggotaKelas>,
     *     excludedTahunAjaranIds: list<int>,
     *     hiddenRegisteredCount: int,
     *     hiddenInactiveCount: int,
     *     hiddenWithoutKelasCount: int
     * }
     */
    public function getShowData(Ekstrakurikuler $ekstrakurikuler, ?User $user = null): array
    {
        $ekstrakurikuler->loadMissing([
            'tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
            'pembina:nipy,nama_lengkap,gelar',
        ]);

        $anggotaEkstrakurikuler = $ekstrakurikuler->anggotaEkstrakurikuler()
            ->select([
                'id',
                'anggota_kelas_id',
                'akademik_master_ekstrakuler_id',
                'pendaftaran',
                'nilai',
                'predikat',
                'keterangan',
            ])
            ->when(
                $user !== null,
                static fn (Builder $query) => app(UnitScopeService::class)->scopeByKelasSekolah($query, $user, 'anggotaKelas.kelas')
            )
            ->with([
                'anggotaKelas:id,siswa_nis,akademik_master_kelas_id,pendaftaran',
                'anggotaKelas.siswa:nis,nama_lengkap,nisn,jenis_kelamin,status',
                'anggotaKelas.kelas:id,akademik_master_tahun_ajaran_id,akademik_master_sekolah_id,nama_kelas,jenjang_kelas,tingkatan_kelas',
            ])
            ->orderBy('anggota_kelas_id')
            ->orderBy('id')
            ->get();

        $candidatePayload = $this->anggotaService()->getCandidateAnggotaKelasForEkstrakurikuler($ekstrakurikuler, $user);

        return [
            'ekstrakurikuler' => $ekstrakurikuler,
            'anggotaEkstrakurikuler' => $anggotaEkstrakurikuler,
            'stats' => $this->computeMemberGenderStatsFrom(
                $anggotaEkstrakurikuler,
                static fn ($item): ?Siswa => $item instanceof AnggotaEkstrakurikuler ? $item->anggotaKelas?->siswa : null
            ),
            'kandidatAnggotaKelas' => $candidatePayload['anggotaKelas'],
            'excludedTahunAjaranIds' => $candidatePayload['excludedTahunAjaranIds'],
            'hiddenRegisteredCount' => $candidatePayload['hiddenRegisteredCount'],
            'hiddenInactiveCount' => $candidatePayload['hiddenInactiveCount'],
            'hiddenWithoutKelasCount' => $candidatePayload['hiddenWithoutKelasCount'],
        ];
    }

    /**
     * Mengambil instance service anggota ekstrakurikuler.
     */
    private function anggotaService(): AnggotaEkstrakurikulerService
    {
        return app(AnggotaEkstrakurikulerService::class);
    }

    /**
     * Mengambil daftar opsi dropdown untuk form tambah dan edit ekstrakurikuler.
     *
     * @return array{
     *     tahunAjaran: Collection<int, TahunAjaran>,
     *     karyawan: Collection<int, Karyawan>,
     *     unitOptions: list<string>
     * }
     */
    public function getFormOptions(?User $user = null): array
    {
        $unitScope = app(UnitScopeService::class);
        $context = $unitScope->resolveContext($user);
        $unitOptions = match (true) {
            ($context['activeSekolahId'] ?? null) === UnitScopeService::EMPTY_SCOPE_SENTINEL => [],
            ($context['activeJenjang'] ?? null) !== null => [$context['activeJenjang']],
            default => Ekstrakurikuler::UNIT_OPTIONS,
        };

        return [
            'tahunAjaran' => TahunAjaran::query()
                ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
                ->orderByDesc('nama_tahun_ajaran')
                ->orderBy('semester')
                ->get(),
            'karyawan' => $unitScope->getOrderedEmployees($user),
            'unitOptions' => $unitOptions,
        ];
    }

    /**
     * Menyimpan data ekstrakurikuler baru.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $user = null): Ekstrakurikuler
    {
        $this->authorizeUnitWrite($user, $data['unit'] ?? null);

        return Ekstrakurikuler::create($data);
    }

    /**
     * Memperbarui data ekstrakurikuler dan menyinkronkan ulang predikat serta deskripsi rapor
     * anggota yang sudah memiliki nilai apabila KKM atau Materi berubah.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Ekstrakurikuler $ekstrakurikuler, array $data, ?User $user = null): bool
    {
        $this->authorizeUnitWrite($user, $data['unit'] ?? null);

        $updated = $ekstrakurikuler->update($data);

        if ($updated) {
            $kkm = (int) ($ekstrakurikuler->kkm ?: Ekstrakurikuler::DEFAULT_KKM);
            $materi = $ekstrakurikuler->materi;
            $nama = $ekstrakurikuler->nama_ekstrakurikuler;

            $scoredMembers = $ekstrakurikuler->anggotaEkstrakurikuler()
                ->whereNotNull('nilai')
                ->get();

            foreach ($scoredMembers as $member) {
                $range = Ekstrakurikuler::resolvePredikatForNilai($member->nilai, $kkm);
                $newPredikat = $range['predikat'] ?? null;
                $newKeterangan = Ekstrakurikuler::buildAutoDeskripsi($newPredikat, $materi, $nama);

                if ($member->predikat !== $newPredikat || $member->keterangan !== $newKeterangan) {
                    $member->update([
                        'predikat' => $newPredikat,
                        'keterangan' => $newKeterangan,
                    ]);
                }
            }
        }

        return $updated;
    }

    /**
     * Menghapus data ekstrakurikuler.
     */
    public function delete(Ekstrakurikuler $ekstrakurikuler): bool
    {
        return (bool) $ekstrakurikuler->delete();
    }

    /**
     * Memastikan unit ekstrakurikuler sesuai cakupan jenjang user aktif.
     */
    private function authorizeUnitWrite(?User $user, mixed $unit): void
    {
        if ($user === null) {
            return;
        }

        $unitScope = app(UnitScopeService::class);
        $unitScope->authorizeJenjang($user, is_string($unit) ? $unit : null);

        $context = $unitScope->resolveContext($user);
        if ($context['isSuperAdmin'] && ! $context['isAllUnitsMode'] && $context['activeJenjang'] !== null) {
            if (strtoupper(trim((string) $unit)) !== $context['activeJenjang']) {
                abort(403, 'Unit ekstrakurikuler berada di luar unit yang sedang Anda pilih di switcher.');
            }
        }
    }
}
