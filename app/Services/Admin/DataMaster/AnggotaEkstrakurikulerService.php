<?php

namespace App\Services\Admin\DataMaster;

use App\Models\Admin\DataMaster\AnggotaEkstrakurikuler;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\User;
use App\Services\Admin\DataMaster\Concerns\ManagesTahunAjaranMembership;
use App\Services\Admin\UnitScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class AnggotaEkstrakurikulerService
{
    use ManagesTahunAjaranMembership;

    private const string GROUP_RELATION = 'ekstrakurikuler';

    private const string GROUP_FOREIGN_KEY = 'akademik_master_ekstrakuler_id';

    private const string NESTED_SISWA_MEMBERSHIP_RELATION = 'anggotaEkstrakurikuler.ekstrakurikuler';

    private const string ENTITY_LABEL = 'ekstrakurikuler';

    /**
     * Membangun query daftar anggota ekstrakurikuler beserta relasi kelas dan siswa tanpa N+1.
     *
     * @return Builder<AnggotaEkstrakurikuler>
     */
    public function buildIndexQuery(
        ?int $tahunAjaranId = null,
        ?int $ekstrakurikulerId = null,
        ?int $kelasId = null,
        ?User $user = null
    ): Builder {
        return AnggotaEkstrakurikuler::query()
            ->select([
                'id',
                'anggota_kelas_id',
                self::GROUP_FOREIGN_KEY,
                'pendaftaran',
                'nilai',
                'predikat',
                'keterangan',
            ])
            ->withMasterRelations()
            ->when(
                $user !== null,
                static fn (Builder $query) => app(UnitScopeService::class)->scopeByKelasSekolah($query, $user, 'anggotaKelas.kelas')
            )
            ->when($tahunAjaranId !== null, fn (Builder $query) => $query->forTahunAjaran($tahunAjaranId))
            ->when($ekstrakurikulerId !== null, fn (Builder $query) => $query->forEkstrakurikuler($ekstrakurikulerId))
            ->when($kelasId !== null, fn (Builder $query) => $query->forKelas($kelasId))
            ->orderByDesc(self::GROUP_FOREIGN_KEY)
            ->orderBy('anggota_kelas_id')
            ->orderBy('id');
    }

    /**
     * Mengambil semua data anggota ekstrakurikuler dengan filter opsional tanpa N+1.
     *
     * @return Collection<int, AnggotaEkstrakurikuler>
     */
    public function getAll(
        ?int $tahunAjaranId = null,
        ?int $ekstrakurikulerId = null,
        ?int $kelasId = null,
        ?User $user = null
    ): Collection {
        return $this->buildIndexQuery($tahunAjaranId, $ekstrakurikulerId, $kelasId, $user)->get();
    }

    /**
     * Mengambil daftar opsi filter untuk halaman indeks anggota ekstrakurikuler.
     *
     * @return array{
     *     tahunAjaran: Collection<int, TahunAjaran>,
     *     ekstrakurikuler: Collection<int, Ekstrakurikuler>,
     *     kelas: Collection<int, Kelas>
     * }
     */
    public function getFilterOptions(?User $user = null): array
    {
        return [
            ...$this->buildSharedMembershipFilterOptions($user),
            'ekstrakurikuler' => $this->getEkstrakurikulerOptions($user),
        ];
    }

    /**
     * Mengambil daftar opsi dropdown untuk form edit anggota ekstrakurikuler tanpa N+1.
     *
     * @return array{
     *     ekstrakurikuler: Collection<int, Ekstrakurikuler>,
     *     anggotaKelas: Collection<int, AnggotaKelas>
     * }
     */
    public function getFormOptions(?AnggotaEkstrakurikuler $anggotaEkstrakurikuler = null, ?User $user = null): array
    {
        $tahunAjaranId = $anggotaEkstrakurikuler?->ekstrakurikuler?->akademik_master_tahun_ajaran_id;

        $anggotaKelas = $this->scopeAnggotaKelasByUser($this->baseAnggotaKelasFormQuery(), $user)
            ->when(
                $tahunAjaranId !== null,
                fn (Builder $query) => $query->whereHas(
                    'kelas',
                    fn (Builder $kelasQuery) => $kelasQuery->where('akademik_master_tahun_ajaran_id', (int) $tahunAjaranId)
                )
            )
            ->get();

        return [
            'ekstrakurikuler' => $this->getEkstrakurikulerOptions($user),
            'anggotaKelas' => $anggotaKelas,
        ];
    }

    /**
     * Mengambil opsi form tambah anggota ekstrakurikuler berdasarkan daftar Anggota Kelas aktif
     * pada tahun ajaran tujuan yang belum terdaftar ekstrakurikuler di tahun ajaran tersebut.
     *
     * @return array{
     *     ekstrakurikuler: Collection<int, Ekstrakurikuler>,
     *     anggotaKelas: Collection<int, AnggotaKelas>,
     *     excludedTahunAjaranIds: list<int>,
     *     hiddenRegisteredCount: int,
     *     hiddenInactiveCount: int,
     *     hiddenWithoutKelasCount: int
     * }
     */
    public function getCreateFormOptions(?int $targetEkstrakurikulerId = null, ?User $user = null): array
    {
        $ekstrakurikuler = $this->getEkstrakurikulerOptions($user);
        $targetTahunAjaranIds = $this->resolveExcludedTahunAjaranIds($ekstrakurikuler, $targetEkstrakurikulerId);

        return [
            'ekstrakurikuler' => $ekstrakurikuler,
            ...$this->buildCandidateAnggotaKelasPayloadFor(
                $targetTahunAjaranIds,
                $this->buildCreateAnggotaKelasQuery($targetTahunAjaranIds, $user),
                self::NESTED_SISWA_MEMBERSHIP_RELATION,
                $user
            ),
        ];
    }

    /**
     * Mengambil kandidat Anggota Kelas aktif beserta ringkasan yang disembunyikan
     * untuk halaman detail ekstrakurikuler.
     *
     * @return array{
     *     anggotaKelas: Collection<int, AnggotaKelas>,
     *     excludedTahunAjaranIds: list<int>,
     *     hiddenRegisteredCount: int,
     *     hiddenInactiveCount: int,
     *     hiddenWithoutKelasCount: int
     * }
     */
    public function getCandidateAnggotaKelasForEkstrakurikuler(Ekstrakurikuler $ekstrakurikuler, ?User $user = null): array
    {
        $targetTahunAjaranIds = $ekstrakurikuler->akademik_master_tahun_ajaran_id !== null
            ? [(int) $ekstrakurikuler->akademik_master_tahun_ajaran_id]
            : [];
        $targetSifat = $ekstrakurikuler->sifat ?: Ekstrakurikuler::SIFAT_PILIHAN;

        $candidateQuery = $this->scopeAnggotaKelasByUser($this->baseAnggotaKelasFormQuery(), $user)
            ->whereHas('siswa', fn (Builder $siswaQuery) => $siswaQuery->active())
            ->when(
                $targetTahunAjaranIds !== [],
                fn (Builder $query) => $query
                    ->whereHas(
                        'kelas',
                        fn (Builder $kelasQuery) => $kelasQuery->whereIn('akademik_master_tahun_ajaran_id', $targetTahunAjaranIds)
                    )
                    ->whereDoesntHave(
                        'siswa.'.self::NESTED_SISWA_MEMBERSHIP_RELATION,
                        fn (Builder $groupQuery) => $groupQuery
                            ->whereIn($groupQuery->qualifyColumn('akademik_master_tahun_ajaran_id'), $targetTahunAjaranIds)
                            ->where($groupQuery->qualifyColumn('sifat'), $targetSifat)
                    )
            );

        $anggotaKelas = $candidateQuery->get();

        $hiddenRegisteredCount = $targetTahunAjaranIds === []
            ? 0
            : $this->scopeAnggotaKelasByUser(AnggotaKelas::query(), $user)
                ->whereHas('siswa', fn (Builder $siswaQuery) => $siswaQuery->active())
                ->whereHas('kelas', fn (Builder $kelasQuery) => $kelasQuery->whereIn('akademik_master_tahun_ajaran_id', $targetTahunAjaranIds))
                ->whereHas(
                    'siswa.'.self::NESTED_SISWA_MEMBERSHIP_RELATION,
                    fn (Builder $groupQuery) => $groupQuery
                        ->whereIn($groupQuery->qualifyColumn('akademik_master_tahun_ajaran_id'), $targetTahunAjaranIds)
                        ->where($groupQuery->qualifyColumn('sifat'), $targetSifat)
                )
                ->count();

        $hiddenInactiveCount = $this->scopeAnggotaKelasByUser(AnggotaKelas::query(), $user)
            ->whereHas('siswa', fn (Builder $siswaQuery) => $siswaQuery->inactive())
            ->when(
                $targetTahunAjaranIds !== [],
                fn (Builder $query) => $query->whereHas(
                    'kelas',
                    fn (Builder $kelasQuery) => $kelasQuery->whereIn('akademik_master_tahun_ajaran_id', $targetTahunAjaranIds)
                )
            )
            ->count();

        $hiddenWithoutKelasCount = $targetTahunAjaranIds === []
            ? 0
            : Siswa::query()
                ->active()
                ->when(
                    $user !== null,
                    static fn (Builder $query) => app(UnitScopeService::class)->scopeSiswaQuery($query, $user)
                )
                ->whereDoesntHave(
                    'anggotaKelas.kelas',
                    fn (Builder $kelasQuery) => $kelasQuery->whereIn('akademik_master_tahun_ajaran_id', $targetTahunAjaranIds)
                )
                ->count();

        return [
            'anggotaKelas' => $anggotaKelas,
            'excludedTahunAjaranIds' => $targetTahunAjaranIds,
            'hiddenRegisteredCount' => $hiddenRegisteredCount,
            'hiddenInactiveCount' => $hiddenInactiveCount,
            'hiddenWithoutKelasCount' => $hiddenWithoutKelasCount,
        ];
    }

    /**
     * Membangun query kandidat Anggota Kelas pada form tambah anggota ekstrakurikuler.
     *
     * @param  list<int>  $targetTahunAjaranIds
     * @return Builder<AnggotaKelas>
     */
    public function buildCreateAnggotaKelasQuery(array $targetTahunAjaranIds = [], ?User $user = null): Builder
    {
        return $this->scopeAnggotaKelasByUser(
            $this->applyCandidateAnggotaKelasFilters(
                $this->baseAnggotaKelasFormQuery(),
                $targetTahunAjaranIds,
                self::NESTED_SISWA_MEMBERSHIP_RELATION
            ),
            $user
        );
    }

    /**
     * Mencari ID anggota kelas yang tahun ajaran kelasnya tidak sama dengan tahun ajaran ekstrakurikuler tujuan.
     *
     * @param  list<int>  $anggotaKelasIds
     * @return list<int>
     */
    public function findMismatchedTahunAjaranAnggotaKelas(array $anggotaKelasIds, int $tahunAjaranId): array
    {
        return $this->findMismatchedTahunAjaranAnggotaKelasIds($anggotaKelasIds, $tahunAjaranId);
    }

    /**
     * Mencari daftar NIS siswa dari anggota kelas terpilih yang sudah terdaftar di ekstrakurikuler
     * pada tahun ajaran/semester yang sama.
     *
     * @param  list<int>  $anggotaKelasIds
     * @return list<string>
     */
    public function findConflictingAnggotaKelasInTahunAjaran(
        array $anggotaKelasIds,
        int $tahunAjaranId,
        ?int $ignoreAnggotaEkstrakurikulerId = null,
        bool $lockForUpdate = false,
        ?string $sifat = null
    ): array {
        return $this->findConflictingMemberNisInTahunAjaran(
            AnggotaEkstrakurikuler::class,
            $anggotaKelasIds,
            $tahunAjaranId,
            $ignoreAnggotaEkstrakurikulerId,
            $lockForUpdate,
            $sifat
        );
    }

    /**
     * Menyimpan satu atau beberapa anggota ekstrakurikuler secara atomik dalam satu transaksi.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, AnggotaEkstrakurikuler>
     */
    public function store(array $data, ?User $user = null): Collection
    {
        return $this->storeAnggotaKelasMemberships(
            $data,
            AnggotaEkstrakurikuler::class,
            Ekstrakurikuler::class,
            self::GROUP_FOREIGN_KEY,
            self::ENTITY_LABEL,
            $user
        );
    }

    /**
     * Memperbarui data anggota ekstrakurikuler secara atomik dan menyinkronkan ekstrakurikuler aktif siswa.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(AnggotaEkstrakurikuler $anggotaEkstrakurikuler, array $data, ?User $user = null): bool
    {
        return $this->updateAnggotaKelasMembership(
            $anggotaEkstrakurikuler,
            $data,
            AnggotaEkstrakurikuler::class,
            Ekstrakurikuler::class,
            self::GROUP_RELATION,
            self::GROUP_FOREIGN_KEY,
            self::ENTITY_LABEL,
            $user
        );
    }

    /**
     * Menghapus anggota ekstrakurikuler dan membersihkan ekstrakurikuler aktif siswa jika tahun ajaran aktif.
     */
    public function delete(AnggotaEkstrakurikuler $anggotaEkstrakurikuler): bool
    {
        return $this->deleteAnggotaKelasMembership(
            $anggotaEkstrakurikuler,
            self::GROUP_RELATION,
            self::GROUP_FOREIGN_KEY
        );
    }

    /**
     * Query dasar daftar Anggota Kelas beserta relasi siswa, kelas, dan riwayat ekstrakurikuler.
     *
     * @return Builder<AnggotaKelas>
     */
    private function baseAnggotaKelasFormQuery(): Builder
    {
        return AnggotaKelas::query()
            ->select([
                'id',
                'siswa_nis',
                'akademik_master_kelas_id',
                'pendaftaran',
            ])
            ->with([
                'siswa:nis,akademik_master_ekstrakuler_id,nama_lengkap,jenis_kelamin,nisn,status',
                'siswa.ekstrakurikuler:id,akademik_master_tahun_ajaran_id,nama_ekstrakurikuler,unit,sifat',
                'siswa.ekstrakurikuler.tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                'siswa.anggotaEkstrakurikuler:akademik_master_anggota_ekstrakuler.id,akademik_master_anggota_ekstrakuler.anggota_kelas_id,akademik_master_anggota_ekstrakuler.akademik_master_ekstrakuler_id,akademik_master_anggota_ekstrakuler.pendaftaran',
                'siswa.anggotaEkstrakurikuler.ekstrakurikuler:id,akademik_master_tahun_ajaran_id,nama_ekstrakurikuler,unit,sifat',
                'siswa.anggotaEkstrakurikuler.ekstrakurikuler.tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                'kelas:id,akademik_master_tahun_ajaran_id,nama_kelas,jenjang_kelas,tingkatan_kelas',
                'kelas.tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
            ])
            ->orderBy('akademik_master_kelas_id')
            ->orderBy('siswa_nis')
            ->orderBy('id');
    }

    /**
     * Mengambil daftar ekstrakurikuler beserta relasi tahun ajaran dan pembina tanpa N+1.
     *
     * @return Collection<int, Ekstrakurikuler>
     */
    private function getEkstrakurikulerOptions(?User $user = null): Collection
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
            ])
            ->when(
                $user !== null,
                static fn (Builder $query) => app(UnitScopeService::class)->scopeByJenjang($query, $user, 'unit')
            )
            ->with([
                'tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                'pembina:nipy,nama_lengkap,gelar',
            ])
            ->orderByDesc('akademik_master_tahun_ajaran_id')
            ->orderBy('unit')
            ->orderBy('nama_ekstrakurikuler')
            ->get();
    }
}
