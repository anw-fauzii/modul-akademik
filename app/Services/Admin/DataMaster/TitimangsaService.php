<?php

namespace App\Services\Admin\DataMaster;

use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Models\User;
use App\Services\Admin\UnitScopeService;
use App\Support\Sqid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class TitimangsaService
{
    private const array INDEX_COLUMNS = [
        'id',
        'akademik_master_tahun_ajaran_id',
        'akademik_master_sekolah_id',
        'jenjang_kelas',
        'tingkatan_kelas',
        'periode',
        'tempat',
        'tanggal_titimangsa',
        'kepala_sekolah_nipy',
        'nama_kepala_sekolah_snapshot',
        'jabatan_kepala_sekolah',
        'status',
    ];

    public function __construct(
        protected ?UnitScopeService $unitScopeService = null
    ) {
        $this->unitScopeService ??= app(UnitScopeService::class);
    }

    /**
     * Membangun query daftar titimangsa dengan eager loading tanpa N+1.
     *
     * @param  array{
     *     tahun_ajaran_id?: string|int|null,
     *     sekolah_id?: string|int|null,
     *     jenjang_kelas?: string|null,
     *     periode?: string|null
     * }  $filters
     * @return Builder<Titimangsa>
     */
    public function buildIndexQuery(array $filters = [], ?User $user = null): Builder
    {
        $tahunAjaranId = isset($filters['tahun_ajaran_id']) && ctype_digit((string) $filters['tahun_ajaran_id'])
            ? (int) $filters['tahun_ajaran_id']
            : null;
        $sekolahId = $this->parseSekolahFilter($filters['sekolah_id'] ?? null);
        $jenjang = strtoupper(trim((string) ($filters['jenjang_kelas'] ?? '')));
        $periode = strtolower(trim((string) ($filters['periode'] ?? '')));

        $query = Titimangsa::query()
            ->select(self::INDEX_COLUMNS)
            ->withMasterRelations()
            ->when(
                $tahunAjaranId !== null && $tahunAjaranId > 0,
                static fn (Builder $query) => $query->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
            )
            ->when(
                $sekolahId !== null && $sekolahId > 0,
                static fn (Builder $query) => $query->where('akademik_master_sekolah_id', $sekolahId)
            )
            ->when(
                $jenjang !== '',
                static fn (Builder $query) => $query->where('jenjang_kelas', $jenjang)
            )
            ->when(
                $periode !== '' && array_key_exists($periode, Titimangsa::PERIODE_OPTIONS),
                static fn (Builder $query) => $query->where('periode', $periode)
            );

        return $this->unitScopeService
            ->scopeBySekolah($query, $user)
            ->orderByDesc('akademik_master_tahun_ajaran_id')
            ->orderBy('akademik_master_sekolah_id')
            ->orderBy('jenjang_kelas')
            ->orderByRaw("CASE WHEN tingkatan_kelas = '*' THEN 0 ELSE 1 END")
            ->orderBy('tingkatan_kelas')
            ->orderBy('periode')
            ->orderBy('id');
    }

    /**
     * Mengambil semua data titimangsa sesuai filter tanpa N+1.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Titimangsa>
     */
    public function getAll(array $filters = [], ?User $user = null): Collection
    {
        return $this->buildIndexQuery($filters, $user)->get();
    }

    /**
     * Mengambil data lengkap halaman indeks titimangsa beserta opsi filter.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     titimangsa: Collection<int, Titimangsa>,
     *     filters: array{tahun_ajaran_id: string, sekolah_id: string, jenjang_kelas: string, periode: string},
     *     tahunAjaranOptions: Collection<int, TahunAjaran>,
     *     sekolahOptions: Collection<int, Sekolah>,
     *     jenjangOptions: list<string>,
     *     periodeOptions: array<string, string>
     * }
     */
    public function getIndexData(array $filters = [], ?User $user = null): array
    {
        $parsedSekolahId = $this->parseSekolahFilter($filters['sekolah_id'] ?? null);

        $normalizedFilters = [
            'tahun_ajaran_id' => trim((string) ($filters['tahun_ajaran_id'] ?? '')),
            'sekolah_id' => $parsedSekolahId !== null ? (string) $parsedSekolahId : '',
            'jenjang_kelas' => strtoupper(trim((string) ($filters['jenjang_kelas'] ?? ''))),
            'periode' => strtolower(trim((string) ($filters['periode'] ?? ''))),
        ];

        $selectableSchools = $this->unitScopeService->getSelectableSchools($user);
        $allowedJenjangs = $selectableSchools
            ->map(static fn (Sekolah $s): string => strtoupper(trim((string) $s->jenjang_kelas)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'titimangsa' => $this->getAll($normalizedFilters, $user),
            'filters' => $normalizedFilters,
            'tahunAjaranOptions' => TahunAjaran::query()
                ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
                ->orderByDesc('is_active')
                ->orderByDesc('nama_tahun_ajaran')
                ->orderBy('semester')
                ->get(),
            'sekolahOptions' => $selectableSchools,
            'jenjangOptions' => $allowedJenjangs !== [] ? $allowedJenjangs : Titimangsa::JENJANG_OPTIONS,
            'periodeOptions' => Titimangsa::PERIODE_OPTIONS,
        ];
    }

    /**
     * Mengambil daftar opsi dropdown untuk form tambah dan edit titimangsa.
     *
     * @return array{
     *     tahunAjaran: Collection<int, TahunAjaran>,
     *     sekolahOptions: Collection<int, Sekolah>,
     *     activeSekolahId: ?int,
     *     karyawan: Collection<int, Karyawan>,
     *     jenjangOptions: list<string>,
     *     periodeOptions: array<string, string>
     * }
     */
    public function getFormOptions(?User $user = null): array
    {
        $unitContext = $this->unitScopeService->resolveContext($user);
        $selectableSchools = $this->unitScopeService->getSelectableSchools($user);
        $allowedJenjangs = $selectableSchools
            ->map(static fn (Sekolah $s): string => strtoupper(trim((string) $s->jenjang_kelas)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'tahunAjaran' => TahunAjaran::query()
                ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
                ->orderByDesc('is_active')
                ->orderByDesc('nama_tahun_ajaran')
                ->orderBy('semester')
                ->get(),
            'sekolahOptions' => $selectableSchools,
            'activeSekolahId' => ($unitContext['activeSekolahId'] ?? null) > 0 ? $unitContext['activeSekolahId'] : null,
            'karyawan' => $this->unitScopeService->getOrderedEmployees($user),
            'jenjangOptions' => $allowedJenjangs !== [] ? $allowedJenjangs : Titimangsa::JENJANG_OPTIONS,
            'periodeOptions' => Titimangsa::PERIODE_OPTIONS,
        ];
    }

    /**
     * Menemukan titimangsa aktif paling spesifik untuk kelas & periode dalam 1 query (siap dipakai PDF Rapor).
     */
    public function resolveForKelas(Kelas $kelas, string $periode): ?Titimangsa
    {
        $taId = (int) $kelas->akademik_master_tahun_ajaran_id;
        $sekolahId = $kelas->akademik_master_sekolah_id !== null && (int) $kelas->akademik_master_sekolah_id > 0
            ? (int) $kelas->akademik_master_sekolah_id
            : null;
        $jenjang = strtoupper(trim((string) $kelas->jenjang_kelas));
        $tingkatan = trim((string) $kelas->tingkatan_kelas);
        $normPeriode = strtolower(trim($periode));

        if ($taId <= 0 || ($jenjang === '' && $sekolahId === null) || ! array_key_exists($normPeriode, Titimangsa::PERIODE_OPTIONS)) {
            return null;
        }

        $tingkatKeys = $tingkatan !== '' && $tingkatan !== Titimangsa::TINGKATAN_SEMUA
            ? [$tingkatan, Titimangsa::TINGKATAN_SEMUA]
            : [Titimangsa::TINGKATAN_SEMUA];

        $candidates = Titimangsa::query()
            ->select(self::INDEX_COLUMNS)
            ->withMasterRelations()
            ->where('akademik_master_tahun_ajaran_id', $taId)
            ->where(static function (Builder $query) use ($sekolahId, $jenjang): void {
                if ($sekolahId !== null) {
                    $query->where('akademik_master_sekolah_id', $sekolahId)
                        ->orWhere(static function (Builder $fallback) use ($jenjang): void {
                            $fallback->whereNull('akademik_master_sekolah_id')
                                ->where('jenjang_kelas', $jenjang);
                        });
                } else {
                    $query->where('jenjang_kelas', $jenjang);
                }
            })
            ->where('periode', $normPeriode)
            ->whereIn('tingkatan_kelas', $tingkatKeys)
            ->where('status', true)
            ->get();

        return Titimangsa::resolveFromCollection($candidates, $taId, $jenjang, $tingkatan, $normPeriode, $sekolahId);
    }

    /**
     * Menyimpan pengaturan titimangsa baru.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $user = null): Titimangsa
    {
        return Titimangsa::create($this->prepareAttributes($data, $user));
    }

    /**
     * Memperbarui pengaturan titimangsa.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Titimangsa $titimangsa, array $data, ?User $user = null): bool
    {
        return $titimangsa->update($this->prepareAttributes($data, $user));
    }

    /**
     * Menghapus pengaturan titimangsa.
     */
    public function delete(Titimangsa $titimangsa): bool
    {
        return (bool) $titimangsa->delete();
    }

    /**
     * Mengubah status aktif/nonaktif titimangsa secara cepat.
     */
    public function toggleStatus(Titimangsa $titimangsa): bool
    {
        return $titimangsa->update([
            'status' => ! (bool) $titimangsa->status,
        ]);
    }

    /**
     * Menormalisasi atribut serta mengisi snapshot nama Kepala Sekolah otomatis saat memilih NIPY karyawan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepareAttributes(array $data, ?User $user = null): array
    {
        $nipy = isset($data['kepala_sekolah_nipy']) ? trim((string) $data['kepala_sekolah_nipy']) : '';
        $snapshot = isset($data['nama_kepala_sekolah_snapshot'])
            ? trim((string) $data['nama_kepala_sekolah_snapshot'])
            : '';

        if ($nipy !== '' && $snapshot === '') {
            $kepsek = Karyawan::query()
                ->select(['nipy', 'nama_lengkap', 'gelar'])
                ->where('nipy', $nipy)
                ->first();

            if ($kepsek instanceof Karyawan) {
                $snapshot = $kepsek->nama_gelar;
            }
        }

        $jenjang = strtoupper(trim((string) ($data['jenjang_kelas'] ?? '')));
        $sekolahId = $this->unitScopeService->resolveWritableSekolahId(
            $user,
            $data['akademik_master_sekolah_id'] ?? null,
            $jenjang !== '' ? $jenjang : null
        );

        if ($sekolahId !== null) {
            $sekolah = Sekolah::query()
                ->select(['id', 'jenjang_kelas'])
                ->find($sekolahId);

            if ($sekolah instanceof Sekolah && trim((string) $sekolah->jenjang_kelas) !== '') {
                $jenjang = strtoupper(trim((string) $sekolah->jenjang_kelas));
            }
        }

        $tingkatan = trim((string) ($data['tingkatan_kelas'] ?? ''));

        return [
            'akademik_master_tahun_ajaran_id' => (int) $data['akademik_master_tahun_ajaran_id'],
            'akademik_master_sekolah_id' => $sekolahId,
            'jenjang_kelas' => $jenjang,
            'tingkatan_kelas' => $tingkatan !== '' ? $tingkatan : Titimangsa::TINGKATAN_SEMUA,
            'periode' => strtolower(trim((string) $data['periode'])),
            'tempat' => trim((string) $data['tempat']),
            'tanggal_titimangsa' => $data['tanggal_titimangsa'],
            'kepala_sekolah_nipy' => $nipy !== '' ? $nipy : null,
            'nama_kepala_sekolah_snapshot' => $snapshot !== '' ? $snapshot : null,
            'jabatan_kepala_sekolah' => trim((string) ($data['jabatan_kepala_sekolah'] ?? '')) ?: Titimangsa::DEFAULT_JABATAN,
            'status' => (bool) ($data['status'] ?? true),
        ];
    }

    private function parseSekolahFilter(mixed $raw): ?int
    {
        $val = trim((string) $raw);
        if ($val === '' || $val === 'all') {
            return null;
        }

        if (ctype_digit($val) && (int) $val > 0) {
            return (int) $val;
        }

        return Sqid::decodeFor(Sekolah::class, $val);
    }
}
