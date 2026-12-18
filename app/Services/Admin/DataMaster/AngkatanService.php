<?php

namespace App\Services\Admin\DataMaster;

use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Angkatan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\User;
use App\Services\Admin\UnitScopeService;
use App\Support\Sqid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AngkatanService
{
    private const array INDEX_COLUMNS = [
        'id',
        'akademik_master_sekolah_id',
        'tahun_masuk',
        'kode_angkatan',
        'nama_angkatan',
        'status',
        'keterangan',
    ];

    public function __construct(
        protected ?UnitScopeService $unitScopeService = null
    ) {
        $this->unitScopeService ??= app(UnitScopeService::class);
    }

    /**
     * Membangun query daftar Angkatan beserta agregasi jumlah siswa per status secara anti-N+1.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Angkatan>
     */
    public function buildIndexQuery(array $filters = [], ?User $user = null): Builder
    {
        $sekolahId = $this->parseSekolahFilter($filters['sekolah_id'] ?? null);
        $statusFilter = strtolower(trim((string) ($filters['status'] ?? '')));
        $search = trim((string) ($filters['search'] ?? ''));

        $query = Angkatan::query()
            ->select(self::INDEX_COLUMNS)
            ->withMasterRelations()
            ->withCount([
                'siswa as total_siswa_count',
                'siswa as aktif_siswa_count' => static fn (Builder $q): Builder => $q->where('status', Siswa::STATUS_AKTIF),
                'siswa as lulus_siswa_count' => static fn (Builder $q): Builder => $q->where('status', Siswa::STATUS_LULUS),
                'siswa as keluar_siswa_count' => static fn (Builder $q): Builder => $q->whereIn('status', [
                    Siswa::STATUS_PINDAH,
                    Siswa::STATUS_KELUAR,
                    Siswa::STATUS_NONAKTIF,
                ]),
            ])
            ->when(
                $sekolahId !== null && $sekolahId > 0,
                static fn (Builder $q): Builder => $q->where('akademik_master_sekolah_id', $sekolahId)
            )
            ->when($statusFilter === 'active', static fn (Builder $q): Builder => $q->where('status', true))
            ->when($statusFilter === 'inactive', static fn (Builder $q): Builder => $q->where('status', false))
            ->when($search !== '', static function (Builder $q) use ($search): void {
                $like = "%{$search}%";
                $q->where(static function (Builder $sub) use ($like, $search): void {
                    $sub->where('nama_angkatan', 'like', $like)
                        ->orWhere('kode_angkatan', 'like', $like);
                    if (ctype_digit($search)) {
                        $sub->orWhere('tahun_masuk', (int) $search);
                    }
                });
            });

        return $this->unitScopeService
            ->scopeBySekolah($query, $user)
            ->orderByDesc('tahun_masuk')
            ->orderBy('akademik_master_sekolah_id')
            ->orderBy('id');
    }

    /**
     * Mengambil data lengkap halaman indeks Angkatan beserta ringkasan dan jumlah siswa belum berangkatan.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getIndexData(array $filters = [], ?User $user = null): array
    {
        $sekolahId = $this->parseSekolahFilter($filters['sekolah_id'] ?? null);
        $statusFilter = strtolower(trim((string) ($filters['status'] ?? '')));
        $search = trim((string) ($filters['search'] ?? ''));

        $angkatanList = $this->buildIndexQuery($filters, $user)->get();

        $summary = [
            'total_angkatan' => $angkatanList->count(),
            'angkatan_aktif' => $angkatanList->where('status', true)->count(),
            'total_siswa' => (int) $angkatanList->sum('total_siswa_count'),
            'siswa_aktif' => (int) $angkatanList->sum('aktif_siswa_count'),
            'siswa_lulus' => (int) $angkatanList->sum('lulus_siswa_count'),
        ];

        $unassignedQuery = Siswa::query()->whereNull('akademik_master_angkatan_id');
        $unassignedSiswaCount = $this->unitScopeService->scopeSiswaQuery($unassignedQuery, $user)->count();

        return [
            'angkatan' => $angkatanList,
            'summary' => $summary,
            'unassignedSiswaCount' => $unassignedSiswaCount,
            'sekolahOptions' => $this->unitScopeService->getSelectableSchools($user),
            'filters' => [
                'sekolah_id' => $sekolahId ? (string) $sekolahId : '',
                'status' => in_array($statusFilter, ['active', 'inactive'], true) ? $statusFilter : '',
                'search' => $search,
            ],
        ];
    }

    /**
     * Mengambil data detail 1 Angkatan beserta daftar siswanya (anti-N+1).
     *
     * @return array<string, mixed>
     */
    public function getShowData(Angkatan $angkatan, ?string $statusFilter = null): array
    {
        $angkatan->loadMissing(['sekolah:id,kode_unit,jenjang_kelas,nama_sekolah']);

        $allStudents = Siswa::query()
            ->select([
                'nis',
                'akademik_master_sekolah_id',
                'akademik_master_angkatan_id',
                'akademik_master_kelas_id',
                'jenis_pendaftaran',
                'nama_lengkap',
                'jenis_kelamin',
                'nisn',
                'status',
            ])
            ->with([
                'kelas:id,akademik_master_tahun_ajaran_id,nama_kelas,jenjang_kelas,tingkatan_kelas',
                'kelas.tahunAjaran:id,nama_tahun_ajaran,semester',
            ])
            ->where('akademik_master_angkatan_id', $angkatan->id)
            ->orderBy('nama_lengkap')
            ->orderBy('nis')
            ->get();

        $totalSiswa = $allStudents->count();
        $aktifCount = $allStudents->where('status', Siswa::STATUS_AKTIF)->count();
        $lulusCount = $allStudents->where('status', Siswa::STATUS_LULUS)->count();
        $pindahCount = $allStudents->where('status', Siswa::STATUS_PINDAH)->count();
        $keluarNonaktifCount = $allStudents
            ->whereIn('status', [Siswa::STATUS_KELUAR, Siswa::STATUS_NONAKTIF])
            ->count();

        $normStatus = trim((string) $statusFilter);
        $filteredStudents = $normStatus !== ''
            ? $allStudents->where('status', $normStatus)->values()
            : $allStudents;

        return [
            'angkatan' => $angkatan,
            'students' => $filteredStudents,
            'statusFilter' => $normStatus,
            'stats' => [
                'total' => $totalSiswa,
                'aktif' => $aktifCount,
                'lulus' => $lulusCount,
                'pindah' => $pindahCount,
                'keluar_nonaktif' => $keluarNonaktifCount,
                'retensi_pct' => $totalSiswa > 0
                    ? round((($aktifCount + $lulusCount) / $totalSiswa) * 100, 1)
                    : 0.0,
            ],
        ];
    }

    /**
     * Menyediakan opsi form tambah/edit Angkatan sesuai unit akses pengguna.
     *
     * @return array<string, mixed>
     */
    public function getFormOptions(?User $user = null): array
    {
        $unitContext = $this->unitScopeService->resolveContext($user);

        return [
            'sekolahOptions' => $this->unitScopeService->getSelectableSchools($user),
            'activeSekolahId' => ($unitContext['activeSekolahId'] ?? null) > 0 ? $unitContext['activeSekolahId'] : null,
            'defaultTahunMasuk' => $this->resolveActiveStartYear() ?? (int) date('Y'),
        ];
    }

    /**
     * Mengambil opsi Angkatan untuk dropdown filter/form lintas modul dalam cakupan unit pengguna.
     *
     * @return Collection<int, Angkatan>
     */
    public function getScopedOptions(?User $user = null, bool $onlyActive = false): Collection
    {
        if (! Schema::hasTable('akademik_master_angkatan')) {
            return new Collection;
        }

        $query = Angkatan::query()
            ->select(self::INDEX_COLUMNS)
            ->withMasterRelations()
            ->when($onlyActive, static fn (Builder $q): Builder => $q->where('status', true));

        return $this->unitScopeService
            ->scopeBySekolah($query, $user)
            ->orderByDesc('tahun_masuk')
            ->orderBy('akademik_master_sekolah_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * Menyimpan record Angkatan baru setelah memvalidasi izin unit sekolah pengguna.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $user = null): Angkatan
    {
        return Angkatan::create($this->prepareAttributes($data, $user));
    }

    /**
     * Memperbarui record Angkatan yang ada secara aman sesuai cakupan unit.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Angkatan $angkatan, array $data, ?User $user = null): bool
    {
        return $angkatan->update($this->prepareAttributes($data, $user));
    }

    /**
     * Menghapus data Angkatan (kolom siswa terkait otomatis diset null oleh constraint).
     */
    public function delete(Angkatan $angkatan): bool
    {
        return (bool) $angkatan->delete();
    }

    /**
     * Mengubah status aktif/arsip Angkatan secara cepat.
     */
    public function toggleStatus(Angkatan $angkatan): bool
    {
        $angkatan->status = ! $angkatan->status;

        return $angkatan->save();
    }

    /**
     * Menemukan atau membuat otomatis record Angkatan per unit & tahun masuk secara idempoten.
     */
    public function resolveOrCreateForUnitAndYear(int $sekolahId, int $tahunMasuk): Angkatan
    {
        $existing = Angkatan::query()
            ->where('akademik_master_sekolah_id', $sekolahId)
            ->where('tahun_masuk', $tahunMasuk)
            ->first();

        if ($existing instanceof Angkatan) {
            return $existing;
        }

        $sekolah = Sekolah::query()
            ->select(['id', 'kode_unit', 'jenjang_kelas'])
            ->find($sekolahId);

        $jenjang = strtoupper(trim((string) ($sekolah?->jenjang_kelas ?? '')));
        $unitCode = strtoupper(trim((string) ($sekolah?->kode_unit ?: $jenjang)));

        return Angkatan::create([
            'akademik_master_sekolah_id' => $sekolahId,
            'tahun_masuk' => $tahunMasuk,
            'kode_angkatan' => $unitCode !== '' ? "{$unitCode}-{$tahunMasuk}" : (string) $tahunMasuk,
            'nama_angkatan' => "Angkatan {$tahunMasuk}",
            'status' => true,
        ]);
    }

    /**
     * Menyinkronkan siswa yang belum memiliki `akademik_master_angkatan_id` dalam cakupan unit pengguna.
     *
     * @return array{synced: int, created_angkatan: int}
     */
    public function syncMissingSiswa(?User $user = null): array
    {
        $studentsQuery = Siswa::query()
            ->select(['nis', 'akademik_master_sekolah_id', 'akademik_master_kelas_id'])
            ->with(['kelas:id,akademik_master_tahun_ajaran_id,akademik_master_sekolah_id,jenjang_kelas'])
            ->whereNull('akademik_master_angkatan_id');

        $students = $this->unitScopeService->scopeSiswaQuery($studentsQuery, $user)->get();
        if ($students->isEmpty()) {
            return ['synced' => 0, 'created_angkatan' => 0];
        }

        $tahunMap = TahunAjaran::query()
            ->select(['id', 'nama_tahun_ajaran', 'is_active'])
            ->get()
            ->keyBy('id');

        $activeTa = $tahunMap->firstWhere('is_active', true);
        $fallbackYear = Angkatan::extractStartYear($activeTa?->nama_tahun_ajaran) ?? (int) date('Y');

        $nisList = $students->pluck('nis')->map(static fn ($n): string => (string) $n)->all();
        $anggotaRows = AnggotaKelas::query()
            ->select(['id', 'siswa_nis', 'akademik_master_kelas_id'])
            ->with(['kelas:id,akademik_master_tahun_ajaran_id,akademik_master_sekolah_id,jenjang_kelas'])
            ->whereIn('siswa_nis', $nisList)
            ->orderBy('id')
            ->get();

        $earliestByNis = [];
        foreach ($anggotaRows as $row) {
            $kelas = $row->kelas;
            if (! $kelas instanceof Kelas) {
                continue;
            }
            $year = Angkatan::extractStartYear($tahunMap->get((int) $kelas->akademik_master_tahun_ajaran_id)?->nama_tahun_ajaran);
            $sekolahId = $kelas->akademik_master_sekolah_id !== null ? (int) $kelas->akademik_master_sekolah_id : null;
            if ($year === null || $sekolahId === null) {
                continue;
            }

            $nis = (string) $row->siswa_nis;
            if (! isset($earliestByNis[$nis]) || $year < $earliestByNis[$nis]['tahun']) {
                $earliestByNis[$nis] = ['tahun' => $year, 'sekolah_id' => $sekolahId];
            }
        }

        $groupedNis = [];
        $neededPairs = [];
        foreach ($students as $student) {
            $nis = (string) $student->nis;
            $sekolahId = $student->akademik_master_sekolah_id !== null
                ? (int) $student->akademik_master_sekolah_id
                : ($student->kelas?->akademik_master_sekolah_id !== null ? (int) $student->kelas->akademik_master_sekolah_id : null);

            $year = $student->kelas instanceof Kelas
                ? Angkatan::extractStartYear($tahunMap->get((int) $student->kelas->akademik_master_tahun_ajaran_id)?->nama_tahun_ajaran)
                : null;

            if (isset($earliestByNis[$nis])) {
                $hist = $earliestByNis[$nis];
                if ($sekolahId === null || $hist['sekolah_id'] === $sekolahId) {
                    $sekolahId ??= $hist['sekolah_id'];
                    $year = $hist['tahun'];
                }
            }

            if ($sekolahId === null) {
                continue;
            }

            $year ??= $fallbackYear;
            $key = "{$sekolahId}|{$year}";
            $neededPairs[$key] = ['sekolah_id' => $sekolahId, 'tahun' => $year];
            $groupedNis[$key][] = $nis;
        }

        if ($neededPairs === []) {
            return ['synced' => 0, 'created_angkatan' => 0];
        }

        $synced = 0;
        $createdAngkatan = 0;

        DB::transaction(function () use ($neededPairs, $groupedNis, &$synced, &$createdAngkatan): void {
            $existingIds = Angkatan::query()
                ->select(['id', 'akademik_master_sekolah_id', 'tahun_masuk'])
                ->get()
                ->mapWithKeys(static fn (Angkatan $a): array => ["{$a->akademik_master_sekolah_id}|{$a->tahun_masuk}" => (int) $a->id])
                ->all();

            foreach ($neededPairs as $key => $pair) {
                $angkatanId = $existingIds[$key] ?? null;
                if ($angkatanId === null) {
                    $angkatan = $this->resolveOrCreateForUnitAndYear($pair['sekolah_id'], $pair['tahun']);
                    $angkatanId = (int) $angkatan->id;
                    $existingIds[$key] = $angkatanId;
                    $createdAngkatan++;
                }

                foreach (array_chunk($groupedNis[$key] ?? [], 500) as $chunk) {
                    $synced += Siswa::query()
                        ->whereIn('nis', $chunk)
                        ->whereNull('akademik_master_angkatan_id')
                        ->update(['akademik_master_angkatan_id' => $angkatanId]);
                }
            }
        });

        return [
            'synced' => $synced,
            'created_angkatan' => $createdAngkatan,
        ];
    }

    /**
     * Mengambil 4 digit tahun mulai Tahun Ajaran aktif saat ini.
     */
    public function resolveActiveStartYear(): ?int
    {
        if (! Schema::hasTable('akademik_master_tahun_ajaran')) {
            return null;
        }

        $activeTa = TahunAjaran::query()
            ->select(['id', 'nama_tahun_ajaran'])
            ->where('is_active', true)
            ->first();

        return Angkatan::extractStartYear($activeTa?->nama_tahun_ajaran);
    }

    /**
     * Menyiapkan payload tervalidasi sekaligus mengotorisasi unit sekolah tujuan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepareAttributes(array $data, ?User $user = null): array
    {
        $sekolahId = $this->unitScopeService->resolveWritableSekolahId(
            $user,
            $data['akademik_master_sekolah_id'] ?? null
        );
        $tahunMasuk = (int) $data['tahun_masuk'];

        $sekolah = $sekolahId !== null
            ? Sekolah::query()->select(['id', 'kode_unit', 'jenjang_kelas'])->find($sekolahId)
            : null;
        $jenjang = strtoupper(trim((string) ($sekolah?->jenjang_kelas ?? '')));
        $unitCode = strtoupper(trim((string) ($sekolah?->kode_unit ?: $jenjang)));

        $kode = trim((string) ($data['kode_angkatan'] ?? ''));
        if ($kode === '' && $unitCode !== '') {
            $kode = "{$unitCode}-{$tahunMasuk}";
        }

        return [
            'akademik_master_sekolah_id' => $sekolahId,
            'tahun_masuk' => $tahunMasuk,
            'kode_angkatan' => $kode !== '' ? $kode : null,
            'nama_angkatan' => trim((string) $data['nama_angkatan']),
            'status' => (bool) ($data['status'] ?? true),
            'keterangan' => $data['keterangan'] ?? null,
        ];
    }

    private function parseSekolahFilter(mixed $raw): ?int
    {
        if (! is_string($raw) && ! is_int($raw)) {
            return null;
        }

        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }

        if (ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return Sqid::decodeFor(Sekolah::class, $value);
    }
}
