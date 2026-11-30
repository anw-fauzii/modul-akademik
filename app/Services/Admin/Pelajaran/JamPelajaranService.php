<?php

namespace App\Services\Admin\Pelajaran;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\Pelajaran\JamPelajaran;
use App\Models\User;
use App\Services\Admin\UnitScopeService;
use App\Support\Sqid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class JamPelajaranService
{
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
     * Membangun query daftar jam pelajaran dengan kolom minimal dan eager loading relasi tanpa N+1.
     *
     * @param  array{
     *     sekolah_id?: string|int|null,
     *     unit?: string|null,
     *     search?: string|null
     * }  $filters
     * @return Builder<JamPelajaran>
     */
    public function buildIndexQuery(array $filters = [], ?User $user = null): Builder
    {
        $sekolahId = $this->parseSekolahFilter($filters['sekolah_id'] ?? null);
        $unit = strtoupper(trim((string) ($filters['unit'] ?? '')));
        $search = trim((string) ($filters['search'] ?? ''));

        $query = JamPelajaran::query()
            ->select([
                'id',
                'akademik_master_sekolah_id',
                'jam_ke',
                'unit',
                'jam_mulai',
                'jam_selesai',
                'keterangan',
                'created_at',
            ])
            ->withMasterRelations()
            ->when(
                $sekolahId !== null,
                static fn (Builder $query) => $query->where($query->qualifyColumn('akademik_master_sekolah_id'), $sekolahId)
            )
            ->when(
                $unit !== '' && $unit !== 'ALL',
                static fn (Builder $query) => $query->where($query->qualifyColumn('unit'), $unit)
            )
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $escaped = addcslashes($search, '%_\\');
                $likePattern = '%'.$escaped.'%';

                $query->where(static function (Builder $nested) use ($search, $likePattern): void {
                    if (ctype_digit($search)) {
                        $nested->where($nested->qualifyColumn('jam_ke'), (int) $search)
                            ->orWhere($nested->qualifyColumn('keterangan'), 'like', $likePattern);

                        return;
                    }

                    $nested->where($nested->qualifyColumn('unit'), 'like', $likePattern)
                        ->orWhere($nested->qualifyColumn('jam_mulai'), 'like', $likePattern)
                        ->orWhere($nested->qualifyColumn('jam_selesai'), 'like', $likePattern)
                        ->orWhere($nested->qualifyColumn('keterangan'), 'like', $likePattern);
                });
            });

        return $this->scopeService()
            ->scopeBySekolah($query, $user)
            ->ordered();
    }

    /**
     * Mengambil semua data jam pelajaran sesuai filter opsional tanpa N+1.
     *
     * @param  array{
     *     sekolah_id?: string|int|null,
     *     unit?: string|null,
     *     search?: string|null
     * }  $filters
     * @return Collection<int, JamPelajaran>
     */
    public function getAll(array $filters = [], ?User $user = null): Collection
    {
        return $this->buildIndexQuery($filters, $user)->get();
    }

    /**
     * Mengambil data lengkap halaman indeks jam pelajaran beserta statistik per unit.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     jamPelajaran: Collection<int, JamPelajaran>,
     *     summary: array{
     *         total: int,
     *         per_unit: array<string, array{total: int, jam_pertama: string|null, jam_terakhir: string|null}>
     *     },
     *     filters: array{sekolah_id: string, unit: string, search: string},
     *     sekolahOptions: Collection<int, Sekolah>,
     *     unitOptions: list<string>
     * }
     */
    public function getIndexData(array $input = [], ?User $user = null): array
    {
        $parsedSekolahId = $this->parseSekolahFilter($input['sekolah_id'] ?? null);
        $filters = [
            'sekolah_id' => $parsedSekolahId !== null ? (string) $parsedSekolahId : '',
            'unit' => strtoupper(trim((string) ($input['unit'] ?? ''))),
            'search' => trim((string) ($input['search'] ?? '')),
        ];

        $sekolahOptions = $this->scopeService()->getSelectableSchools($user);
        $allowedJenjangs = $sekolahOptions
            ->map(static fn (Sekolah $s): string => strtoupper(trim((string) $s->jenjang_kelas)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'jamPelajaran' => $this->getAll($filters, $user),
            'summary' => $this->getUnitStatistics($user),
            'filters' => $filters,
            'sekolahOptions' => $sekolahOptions,
            'unitOptions' => $allowedJenjangs !== [] ? $allowedJenjangs : JamPelajaran::UNIT_OPTIONS,
        ];
    }

    /**
     * Mengambil opsi form tambah dan edit jam pelajaran serta saran jam_ke berikutnya per unit dalam 1 query.
     *
     * @return array{
     *     sekolahOptions: Collection<int, Sekolah>,
     *     activeSekolahId: ?int,
     *     unitOptions: list<string>,
     *     nextJamKeByUnit: array<string, int>,
     *     defaultNextJamKe: int
     * }
     */
    public function getFormOptions(?User $user = null): array
    {
        $unitContext = $this->scopeService()->resolveContext($user);
        $sekolahOptions = $this->scopeService()->getSelectableSchools($user);
        $allowedJenjangs = $sekolahOptions
            ->map(static fn (Sekolah $s): string => strtoupper(trim((string) $s->jenjang_kelas)))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $nextJamKeByUnit = $this->getNextJamKeByUnit($user);

        return [
            'sekolahOptions' => $sekolahOptions,
            'activeSekolahId' => ($unitContext['activeSekolahId'] ?? null) > 0 ? $unitContext['activeSekolahId'] : null,
            'unitOptions' => $allowedJenjangs !== [] ? $allowedJenjangs : JamPelajaran::UNIT_OPTIONS,
            'nextJamKeByUnit' => $nextJamKeByUnit,
            'defaultNextJamKe' => min($nextJamKeByUnit),
        ];
    }

    /**
     * Menyimpan data jam pelajaran baru.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $user = null): JamPelajaran
    {
        return JamPelajaran::create($this->prepareAttributes($data, $user));
    }

    /**
     * Memperbarui data jam pelajaran.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(JamPelajaran $jamPelajaran, array $data, ?User $user = null): bool
    {
        return $jamPelajaran->update($this->prepareAttributes($data, $user));
    }

    /**
     * Menghapus data jam pelajaran.
     */
    public function delete(JamPelajaran $jamPelajaran): bool
    {
        return (bool) $jamPelajaran->delete();
    }

    /**
     * Menghitung ringkasan jumlah slot jam pelajaran serta rentang waktu per unit dalam satu query agregat.
     *
     * @return array{
     *     total: int,
     *     per_unit: array<string, array{total: int, jam_pertama: string|null, jam_terakhir: string|null}>
     * }
     */
    private function getUnitStatistics(?User $user = null): array
    {
        $rows = $this->scopeService()
            ->scopeBySekolah(JamPelajaran::query(), $user)
            ->selectRaw('unit, COUNT(*) as total, MIN(jam_mulai) as jam_pertama, MAX(jam_selesai) as jam_terakhir')
            ->groupBy('unit')
            ->get();

        $perUnit = [];
        $total = 0;

        foreach ($rows as $row) {
            $unitName = strtoupper(trim((string) ($row->unit ?? '')));
            $unitTotal = (int) ($row->total ?? 0);

            if ($unitName === '') {
                continue;
            }

            $jamPertama = JamPelajaran::formatTimeShort($row->jam_pertama ?? null);
            $jamTerakhir = JamPelajaran::formatTimeShort($row->jam_terakhir ?? null);

            $perUnit[$unitName] = [
                'total' => $unitTotal,
                'jam_pertama' => $jamPertama === '-' ? null : $jamPertama,
                'jam_terakhir' => $jamTerakhir === '-' ? null : $jamTerakhir,
            ];
            $total += $unitTotal;
        }

        uksort($perUnit, static fn (string $a, string $b): int => JamPelajaran::compareUnitOrder($a, $b));

        return [
            'total' => $total,
            'per_unit' => $perUnit,
        ];
    }

    /**
     * Menghitung saran jam_ke berikutnya per unit dalam satu query GROUP BY untuk mencegah N+1.
     *
     * @return array<string, int>
     */
    private function getNextJamKeByUnit(?User $user = null): array
    {
        $nextByUnit = array_fill_keys(JamPelajaran::UNIT_OPTIONS, 1);

        $rows = $this->scopeService()
            ->scopeBySekolah(JamPelajaran::query(), $user)
            ->selectRaw('unit, MAX(jam_ke) as max_jam_ke')
            ->groupBy('unit')
            ->get();

        foreach ($rows as $row) {
            $unitName = strtoupper(trim((string) ($row->unit ?? '')));
            if ($unitName === '') {
                continue;
            }

            $nextByUnit[$unitName] = ((int) ($row->max_jam_ke ?? 0)) + 1;
        }

        return $nextByUnit;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepareAttributes(array $data, ?User $user = null): array
    {
        $unit = strtoupper(trim((string) ($data['unit'] ?? '')));
        $sekolahId = $this->scopeService()->resolveWritableSekolahId(
            $user,
            $data['akademik_master_sekolah_id'] ?? null,
            $unit !== '' ? $unit : null
        );

        if ($sekolahId !== null) {
            $sekolah = Sekolah::query()->select(['id', 'jenjang_kelas'])->find($sekolahId);
            if ($sekolah instanceof Sekolah && trim((string) $sekolah->jenjang_kelas) !== '') {
                $unit = strtoupper(trim((string) $sekolah->jenjang_kelas));
            }
        }

        $data['akademik_master_sekolah_id'] = $sekolahId;
        if ($unit !== '') {
            $data['unit'] = $unit;
        }

        return $data;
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
