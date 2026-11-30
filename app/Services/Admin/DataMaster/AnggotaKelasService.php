<?php

namespace App\Services\Admin\DataMaster;

use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\User;
use App\Services\Admin\DataMaster\Concerns\ManagesTahunAjaranMembership;
use App\Services\Admin\UnitScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnggotaKelasService
{
    use ManagesTahunAjaranMembership;

    public function __construct(
        protected ?UnitScopeService $unitScopeService = null
    ) {
        $this->unitScopeService ??= app(UnitScopeService::class);
    }

    private function scopeService(): UnitScopeService
    {
        return $this->unitScopeService ??= app(UnitScopeService::class);
    }

    /**
     * Membangun query daftar anggota kelas beserta relasi utama tanpa N+1.
     *
     * @return Builder<AnggotaKelas>
     */
    public function buildIndexQuery(?int $tahunAjaranId = null, ?int $kelasId = null, ?User $user = null): Builder
    {
        $query = AnggotaKelas::query()
            ->select([
                'id',
                'siswa_nis',
                'akademik_master_kelas_id',
                'pendaftaran',
            ])
            ->withMasterRelations()
            ->when($tahunAjaranId !== null, fn (Builder $query) => $query->forTahunAjaran($tahunAjaranId))
            ->when($kelasId !== null, fn (Builder $query) => $query->forKelas($kelasId));

        return $this->scopeService()
            ->scopeByKelasSekolah($query, $user, 'kelas')
            ->orderByDesc('akademik_master_kelas_id')
            ->orderBy('siswa_nis')
            ->orderBy('id');
    }

    /**
     * Mengambil semua data anggota kelas dengan filter opsional tanpa N+1.
     *
     * @return Collection<int, AnggotaKelas>
     */
    public function getAll(?int $tahunAjaranId = null, ?int $kelasId = null, ?User $user = null): Collection
    {
        return $this->buildIndexQuery($tahunAjaranId, $kelasId, $user)->get();
    }

    /**
     * Mengambil daftar opsi filter untuk halaman indeks anggota kelas.
     *
     * @return array{
     *     tahunAjaran: Collection<int, TahunAjaran>,
     *     kelas: Collection<int, Kelas>
     * }
     */
    public function getFilterOptions(?User $user = null): array
    {
        return [
            'tahunAjaran' => TahunAjaran::query()
                ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
                ->orderByDesc('nama_tahun_ajaran')
                ->orderBy('semester')
                ->get(),
            'kelas' => $this->getKelasOptions($user),
        ];
    }

    /**
     * Mengambil daftar opsi dropdown untuk form edit anggota kelas tanpa N+1.
     *
     * @return array{
     *     kelas: Collection<int, Kelas>,
     *     siswa: Collection<int, Siswa>
     * }
     */
    public function getFormOptions(?User $user = null): array
    {
        return [
            'kelas' => $this->getKelasOptions($user),
            'siswa' => $this->scopeService()->scopeSiswaQuery($this->baseSiswaFormQuery(), $user)->get(),
        ];
    }

    /**
     * Mengambil opsi form tambah anggota kelas dengan hanya memuat siswa aktif
     * yang belum terdaftar di Anggota Kelas pada tahun ajaran aktif / tujuan.
     *
     * @return array{
     *     kelas: Collection<int, Kelas>,
     *     siswa: Collection<int, Siswa>,
     *     excludedTahunAjaranIds: list<int>,
     *     hiddenRegisteredCount: int,
     *     hiddenInactiveCount: int
     * }
     */
    public function getCreateFormOptions(?int $targetKelasId = null, ?User $user = null): array
    {
        $kelas = $this->getKelasOptions($user);
        $excludedTahunAjaranIds = $this->resolveExcludedTahunAjaranIds($kelas, $targetKelasId);
        $targetSekolahId = $targetKelasId !== null
            ? $kelas->firstWhere('id', $targetKelasId)?->akademik_master_sekolah_id
            : null;

        return [
            'kelas' => $kelas,
            ...$this->buildCandidateSiswaPayload(
                $excludedTahunAjaranIds,
                $user,
                $targetSekolahId !== null ? (int) $targetSekolahId : null
            ),
        ];
    }

    /**
     * Mengambil kandidat siswa aktif beserta ringkasan siswa yang disembunyikan
     * (sudah terdaftar di tahun ajaran pada kelas tujuan) untuk halaman detail kelas.
     *
     * @return array{
     *     siswa: Collection<int, Siswa>,
     *     excludedTahunAjaranIds: list<int>,
     *     hiddenRegisteredCount: int,
     *     hiddenInactiveCount: int
     * }
     */
    public function getCandidateSiswaForKelas(Kelas $kelas, ?User $user = null): array
    {
        $excludedTahunAjaranIds = $kelas->akademik_master_tahun_ajaran_id !== null
            ? [(int) $kelas->akademik_master_tahun_ajaran_id]
            : [];

        return $this->buildCandidateSiswaPayload(
            $excludedTahunAjaranIds,
            $user,
            $kelas->akademik_master_sekolah_id !== null ? (int) $kelas->akademik_master_sekolah_id : null
        );
    }

    /**
     * Membangun payload kandidat siswa aktif dan jumlah siswa yang disembunyikan.
     *
     * @param  list<int>  $excludedTahunAjaranIds
     * @return array{
     *     siswa: Collection<int, Siswa>,
     *     excludedTahunAjaranIds: list<int>,
     *     hiddenRegisteredCount: int,
     *     hiddenInactiveCount: int
     * }
     */
    private function buildCandidateSiswaPayload(
        array $excludedTahunAjaranIds,
        ?User $user = null,
        ?int $targetSekolahId = null
    ): array {
        $siswa = $this->buildCreateSiswaQuery($excludedTahunAjaranIds, $user, $targetSekolahId)->get();

        $registeredQuery = $this->applyCandidateSekolahFilter(
            $this->scopeService()->scopeSiswaQuery(Siswa::query()->active(), $user),
            $targetSekolahId
        );

        $hiddenRegisteredCount = $excludedTahunAjaranIds === []
            ? 0
            : $registeredQuery
                ->whereHas(
                    'anggotaKelas.kelas',
                    fn (Builder $kelasQuery) => $kelasQuery->whereIn('akademik_master_tahun_ajaran_id', $excludedTahunAjaranIds)
                )
                ->count();

        $hiddenInactiveCount = $this->applyCandidateSekolahFilter(
            $this->scopeService()->scopeSiswaQuery(Siswa::query()->inactive(), $user),
            $targetSekolahId
        )->count();

        return [
            'siswa' => $siswa,
            'excludedTahunAjaranIds' => $excludedTahunAjaranIds,
            'hiddenRegisteredCount' => $hiddenRegisteredCount,
            'hiddenInactiveCount' => $hiddenInactiveCount,
        ];
    }

    /**
     * Membangun query kandidat siswa pada form tambah anggota kelas
     * (hanya siswa berstatus Aktif yang belum terdaftar pada tahun ajaran tujuan).
     *
     * @param  list<int>  $excludedTahunAjaranIds
     * @return Builder<Siswa>
     */
    public function buildCreateSiswaQuery(
        array $excludedTahunAjaranIds = [],
        ?User $user = null,
        ?int $targetSekolahId = null
    ): Builder {
        $query = $this->scopeService()->scopeSiswaQuery($this->baseSiswaFormQuery(), $user);
        $this->applyCandidateSekolahFilter($query, $targetSekolahId);

        return $query
            ->active()
            ->when(
                $excludedTahunAjaranIds !== [],
                fn (Builder $q) => $q->whereDoesntHave(
                    'anggotaKelas.kelas',
                    fn (Builder $kelasQuery) => $kelasQuery->whereIn('akademik_master_tahun_ajaran_id', $excludedTahunAjaranIds)
                )
            );
    }

    /**
     * Menyaring kandidat siswa agar sesuai unit sekolah tujuan (atau siswa yang belum punya unit) tanpa mencampur kampus berbeda.
     *
     * @param  Builder<Siswa>  $query
     * @return Builder<Siswa>
     */
    private function applyCandidateSekolahFilter(Builder $query, ?int $targetSekolahId): Builder
    {
        if ($targetSekolahId === null || $targetSekolahId <= 0) {
            return $query;
        }

        $col = $query->qualifyColumn('akademik_master_sekolah_id');

        return $query->where(static function (Builder $nested) use ($col, $targetSekolahId): void {
            $nested->where($col, $targetSekolahId)
                ->orWhereNull($col);
        });
    }

    /**
     * Query dasar daftar siswa beserta relasi kelas sebelumnya untuk form anggota kelas.
     *
     * @return Builder<Siswa>
     */
    private function baseSiswaFormQuery(): Builder
    {
        return Siswa::query()
            ->select([
                'nis',
                'akademik_master_kelas_id',
                'nama_lengkap',
                'jenis_kelamin',
                'nisn',
                'status',
            ])
            ->with([
                'kelas:id,akademik_master_tahun_ajaran_id,nama_kelas,jenjang_kelas,tingkatan_kelas',
                'kelas.tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                'anggotaKelas:id,siswa_nis,akademik_master_kelas_id,pendaftaran',
                'anggotaKelas.kelas:id,akademik_master_tahun_ajaran_id,nama_kelas,jenjang_kelas,tingkatan_kelas',
                'anggotaKelas.kelas.tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
            ])
            ->orderBy('nama_lengkap')
            ->orderBy('nis');
    }

    /**
     * Mencari daftar NIS yang sudah terdaftar di kelas lain pada tahun ajaran/semester yang sama.
     *
     * @param  list<string>  $nisList
     * @return list<string>
     */
    public function findConflictingNisInTahunAjaran(
        array $nisList,
        int $tahunAjaranId,
        ?int $ignoreAnggotaKelasId = null,
        bool $lockForUpdate = false
    ): array {
        if ($nisList === []) {
            return [];
        }

        return AnggotaKelas::query()
            ->whereIn('siswa_nis', $nisList)
            ->forTahunAjaran($tahunAjaranId)
            ->when(
                $ignoreAnggotaKelasId !== null,
                fn (Builder $query) => $query->whereKeyNot($ignoreAnggotaKelasId)
            )
            ->when($lockForUpdate, fn (Builder $query) => $query->lockForUpdate())
            ->pluck('siswa_nis')
            ->map(static fn (mixed $nis): string => (string) $nis)
            ->all();
    }

    /**
     * Menyimpan satu atau beberapa anggota kelas secara atomik dalam satu transaksi.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, AnggotaKelas>
     */
    public function store(array $data, ?User $user = null): Collection
    {
        $nisList = $this->normalizeBatchIdentifiers($data['siswa_nis']);
        $kelasId = (int) $data['akademik_master_kelas_id'];
        $pendaftaran = (string) $data['pendaftaran'];

        return DB::transaction(function () use ($nisList, $kelasId, $pendaftaran, $user): Collection {
            $kelas = Kelas::query()
                ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'jenjang_kelas'])
                ->with(['tahunAjaran:id,is_active'])
                ->findOrFail($kelasId);

            $this->scopeService()->authorizeSekolahId($user, $kelas->akademik_master_sekolah_id, $kelas->jenjang_kelas);

            $this->assertNoTahunAjaranConflict(
                $nisList,
                (int) $kelas->akademik_master_tahun_ajaran_id
            );

            $created = new Collection;

            foreach ($nisList as $nis) {
                $created->push(AnggotaKelas::create([
                    'siswa_nis' => $nis,
                    'akademik_master_kelas_id' => $kelas->id,
                    'pendaftaran' => $pendaftaran,
                ]));
            }

            if ($kelas->tahunAjaran?->is_active) {
                $siswaUpdates = ['akademik_master_kelas_id' => $kelas->id];
                if ($kelas->akademik_master_sekolah_id !== null) {
                    $siswaUpdates['akademik_master_sekolah_id'] = (int) $kelas->akademik_master_sekolah_id;
                }

                Siswa::query()
                    ->whereIn('nis', $nisList)
                    ->update($siswaUpdates);
            }

            return $created;
        });
    }

    /**
     * Memperbarui data anggota kelas secara atomik dan menyinkronkan kelas aktif siswa.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(AnggotaKelas $anggotaKelas, array $data, ?User $user = null): bool
    {
        $newNis = (string) $data['siswa_nis'];
        $newKelasId = (int) $data['akademik_master_kelas_id'];

        return DB::transaction(function () use ($anggotaKelas, $data, $newNis, $newKelasId, $user): bool {
            $anggotaKelas->loadMissing([
                'kelas:id,akademik_master_tahun_ajaran_id',
                'kelas.tahunAjaran:id,is_active',
            ]);

            $targetKelas = Kelas::query()
                ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'jenjang_kelas'])
                ->with(['tahunAjaran:id,is_active'])
                ->findOrFail($newKelasId);

            $this->scopeService()->authorizeSekolahId($user, $targetKelas->akademik_master_sekolah_id, $targetKelas->jenjang_kelas);

            $this->assertNoTahunAjaranConflict(
                [$newNis],
                (int) $targetKelas->akademik_master_tahun_ajaran_id,
                $anggotaKelas->id
            );

            $oldNis = $anggotaKelas->siswa_nis;
            $oldKelasId = $anggotaKelas->akademik_master_kelas_id;
            $wasActiveYear = (bool) $anggotaKelas->kelas?->tahunAjaran?->is_active;

            $updated = $anggotaKelas->update([
                'siswa_nis' => $newNis,
                'akademik_master_kelas_id' => $targetKelas->id,
                'pendaftaran' => $data['pendaftaran'],
            ]);

            if ($updated) {
                if ($wasActiveYear && ($oldNis !== $newNis || ! $targetKelas->tahunAjaran?->is_active)) {
                    Siswa::query()
                        ->where('nis', $oldNis)
                        ->where('akademik_master_kelas_id', $oldKelasId)
                        ->update(['akademik_master_kelas_id' => null]);
                }

                if ($targetKelas->tahunAjaran?->is_active) {
                    $siswaUpdates = ['akademik_master_kelas_id' => $targetKelas->id];
                    if ($targetKelas->akademik_master_sekolah_id !== null) {
                        $siswaUpdates['akademik_master_sekolah_id'] = (int) $targetKelas->akademik_master_sekolah_id;
                    }

                    Siswa::query()
                        ->where('nis', $newNis)
                        ->update($siswaUpdates);
                }
            }

            return $updated;
        });
    }

    /**
     * Menghapus anggota kelas dan membersihkan kelas aktif siswa jika tahun ajaran masih aktif.
     */
    public function delete(AnggotaKelas $anggotaKelas): bool
    {
        return DB::transaction(function () use ($anggotaKelas): bool {
            $anggotaKelas->loadMissing([
                'kelas:id,akademik_master_tahun_ajaran_id',
                'kelas.tahunAjaran:id,is_active',
            ]);

            $siswaNis = $anggotaKelas->siswa_nis;
            $kelasId = $anggotaKelas->akademik_master_kelas_id;
            $wasActiveYear = (bool) $anggotaKelas->kelas?->tahunAjaran?->is_active;

            $deleted = (bool) $anggotaKelas->delete();

            if ($deleted && $wasActiveYear) {
                Siswa::query()
                    ->where('nis', $siswaNis)
                    ->where('akademik_master_kelas_id', $kelasId)
                    ->update(['akademik_master_kelas_id' => null]);
            }

            return $deleted;
        });
    }

    /**
     * Mengambil daftar kelas beserta relasi tahun ajaran tanpa N+1.
     *
     * @return Collection<int, Kelas>
     */
    private function getKelasOptions(?User $user = null): Collection
    {
        return $this->scopeService()
            ->scopeBySekolah(
                Kelas::query()
                    ->select([
                        'id',
                        'akademik_master_tahun_ajaran_id',
                        'akademik_master_sekolah_id',
                        'nama_kelas',
                        'jenjang_kelas',
                        'tingkatan_kelas',
                    ])
                    ->with([
                        'tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                        'sekolah:id,kode_unit,jenjang_kelas',
                    ]),
                $user
            )
            ->orderByDesc('akademik_master_tahun_ajaran_id')
            ->orderBy('jenjang_kelas')
            ->orderBy('nama_kelas')
            ->get();
    }

    /**
     * Memastikan tidak ada konflik keanggotaan kelas di tahun ajaran yang sama (race-safe).
     *
     * @param  list<string>  $nisList
     *
     * @throws ValidationException
     */
    private function assertNoTahunAjaranConflict(
        array $nisList,
        int $tahunAjaranId,
        ?int $ignoreAnggotaKelasId = null
    ): void {
        $conflicts = $this->findConflictingNisInTahunAjaran(
            $nisList,
            $tahunAjaranId,
            $ignoreAnggotaKelasId,
            lockForUpdate: true
        );

        if ($conflicts !== []) {
            throw ValidationException::withMessages([
                'siswa_nis' => 'Siswa dengan NIS '.implode(', ', $conflicts).' sudah terdaftar di kelas pada tahun ajaran dan semester yang dipilih.',
            ]);
        }
    }
}
