<?php

namespace App\Services\Admin\Informasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Informasi\AgendaSekolah;
use App\Models\User;
use App\Services\Admin\Informasi\Concerns\ManagesInformasiTahunAjaran;
use App\Services\Admin\UnitScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class AgendaSekolahService
{
    use ManagesInformasiTahunAjaran;

    /**
     * Membangun query daftar agenda sekolah beserta eager loading relasi untuk mencegah N+1.
     *
     * @param  array{
     *     tahun_ajaran_id?: string|int|null,
     *     unit?: string|null
     * }  $filters
     * @return Builder<AgendaSekolah>
     */
    public function buildIndexQuery(array $filters = [], ?User $user = null): Builder
    {
        $tahunAjaranId = $this->resolveIntegerTahunAjaranId($filters['tahun_ajaran_id'] ?? null);
        $unit = trim((string) ($filters['unit'] ?? ''));

        $query = AgendaSekolah::query()
            ->select([
                'id',
                'akademik_master_tahun_ajaran_id',
                'akademik_master_sekolah_id',
                'nama_agenda',
                'tanggal',
                'jam',
                'unit',
                'jenis',
            ])
            ->withMasterRelations()
            ->with(['sekolah:id,kode_unit,jenjang_kelas,nama_sekolah'])
            ->orderedChronologically();

        return $this->applyScopeFilters($query, $tahunAjaranId, $unit, $user);
    }

    /**
     * Mengambil semua data agenda sekolah sesuai filter opsional tanpa N+1.
     *
     * @param  array{
     *     tahun_ajaran_id?: string|int|null,
     *     unit?: string|null
     * }  $filters
     * @return Collection<int, AgendaSekolah>
     */
    public function getAll(array $filters = [], ?User $user = null): Collection
    {
        return $this->buildIndexQuery($filters, $user)->get();
    }

    /**
     * Mengambil data lengkap halaman indeks agenda sekolah: default tahun ajaran aktif, filter unit, dan ringkasan per unit.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     agendaSekolah: Collection<int, AgendaSekolah>,
     *     unitSummary: array{total_agenda: int, per_unit: array<string, int>},
     *     filters: array{tahun_ajaran_id: string, unit: string},
     *     tahunAjaranOptions: Collection<int, TahunAjaran>,
     *     activeTahunAjaran: ?TahunAjaran,
     *     unitOptions: list<string>
     * }
     */
    public function getIndexData(array $input = [], ?User $user = null): array
    {
        $context = $this->resolveTahunAjaranContext($input);
        $filters = [
            'tahun_ajaran_id' => $context['tahun_ajaran_id'],
            'unit' => trim((string) ($input['unit'] ?? '')),
        ];

        $unitScope = app(UnitScopeService::class);
        $unitContext = $unitScope->resolveContext($user);
        $unitOptions = match (true) {
            ($unitContext['activeSekolahId'] ?? null) === UnitScopeService::EMPTY_SCOPE_SENTINEL => [],
            ($unitContext['activeJenjang'] ?? null) !== null => array_values(array_unique(['Semua Unit', (string) $unitContext['activeJenjang']])),
            default => AgendaSekolah::UNIT_OPTIONS,
        };

        return [
            'agendaSekolah' => $this->getAll($filters, $user),
            'unitSummary' => $this->getUnitStatistics($context['tahun_ajaran_int'], $user),
            'filters' => $filters,
            'tahunAjaranOptions' => $context['tahunAjaranOptions'],
            'activeTahunAjaran' => $context['activeTahunAjaran'],
            'unitOptions' => $unitOptions,
        ];
    }

    /**
     * Mengambil daftar opsi dropdown untuk form tambah dan edit agenda sekolah.
     *
     * @return array{
     *     tahunAjaran: Collection<int, TahunAjaran>,
     *     unitOptions: list<string>,
     *     sekolahOptions: Collection<int, Sekolah>,
     *     activeSekolahId: ?int,
     *     canCreateGlobalUnit: bool
     * }
     */
    public function getFormOptions(?User $user = null): array
    {
        $unitScope = app(UnitScopeService::class);
        $unitContext = $unitScope->resolveContext($user);
        $canCreateGlobalUnit = $user === null || ($unitContext['isSuperAdmin'] && $unitContext['isAllUnitsMode']);
        $unitOptions = match (true) {
            ($unitContext['activeSekolahId'] ?? null) === UnitScopeService::EMPTY_SCOPE_SENTINEL => [],
            $canCreateGlobalUnit => AgendaSekolah::UNIT_OPTIONS,
            ($unitContext['activeJenjang'] ?? null) !== null => [(string) $unitContext['activeJenjang']],
            default => AgendaSekolah::UNIT_OPTIONS,
        };

        return [
            'tahunAjaran' => $this->getTahunAjaranOptions(),
            'unitOptions' => $unitOptions,
            'sekolahOptions' => $unitScope->getSelectableSchools($user),
            'activeSekolahId' => $unitContext['activeSekolahId'] ?? null,
            'canCreateGlobalUnit' => $canCreateGlobalUnit,
        ];
    }

    /**
     * Menyimpan data agenda sekolah baru (otomatis bertipe siswa pada aplikasi akademik).
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $user = null): AgendaSekolah
    {
        return $this->storeSiswaRecord(AgendaSekolah::class, $this->resolvePayloadWithUnitScope($data, $user));
    }

    /**
     * Memperbarui data agenda sekolah (otomatis mempertahankan tipe siswa).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(AgendaSekolah $agendaSekolah, array $data, ?User $user = null): bool
    {
        return $this->updateSiswaRecord($agendaSekolah, $this->resolvePayloadWithUnitScope($data, $user));
    }

    /**
     * Menghapus data agenda sekolah.
     */
    public function delete(AgendaSekolah $agendaSekolah): bool
    {
        return (bool) $agendaSekolah->delete();
    }

    /**
     * Menghitung ringkasan jumlah agenda per unit dalam satu query agregat.
     *
     * @return array{total_agenda: int, per_unit: array<string, int>}
     */
    private function getUnitStatistics(?int $tahunAjaranId, ?User $user = null): array
    {
        $rows = $this->applyScopeFilters(AgendaSekolah::query(), $tahunAjaranId, '', $user)
            ->selectRaw('unit, COUNT(*) as total')
            ->groupBy('unit')
            ->get();

        $perUnit = [];
        $totalAgenda = 0;

        foreach ($rows as $row) {
            $unitName = trim((string) ($row->unit ?? ''));
            $count = (int) ($row->total ?? 0);

            if ($unitName === '') {
                continue;
            }

            $perUnit[$unitName] = ($perUnit[$unitName] ?? 0) + $count;
            $totalAgenda += $count;
        }

        uksort($perUnit, static fn (string $a, string $b): int => AgendaSekolah::compareUnitOrder($a, $b));

        return [
            'total_agenda' => $totalAgenda,
            'per_unit' => $perUnit,
        ];
    }

    /**
     * Menerapkan filter tahun ajaran dan unit pada query agenda sekolah secara konsisten.
     *
     * @param  Builder<AgendaSekolah>  $query
     * @return Builder<AgendaSekolah>
     */
    private function applyScopeFilters(Builder $query, ?int $tahunAjaranId, string $unit = '', ?User $user = null): Builder
    {
        return $this->applyTahunAjaranAndSiswaScope($query, $tahunAjaranId)
            ->when(
                $user !== null,
                fn (Builder $scoped) => $this->applyUserUnitScope($scoped, $user)
            )
            ->when($unit !== '', function (Builder $scoped) use ($unit): void {
                $variants = $this->buildUnitVariants($unit);
                $scoped->whereIn($scoped->qualifyColumn('unit'), $variants);
            });
    }

    /**
     * Menyaring query agenda berdasarkan unit sekolah user sambil tetap menampilkan agenda Global (`Semua Unit`).
     *
     * @param  Builder<AgendaSekolah>  $query
     * @return Builder<AgendaSekolah>
     */
    private function applyUserUnitScope(Builder $query, ?User $user): Builder
    {
        $context = app(UnitScopeService::class)->resolveContext($user);
        $activeSekolahId = $context['activeSekolahId'];

        if ($activeSekolahId === null) {
            return $query;
        }

        if ($activeSekolahId === UnitScopeService::EMPTY_SCOPE_SENTINEL) {
            return $query->whereRaw('1 = 0');
        }

        $activeJenjang = strtoupper(trim((string) ($context['activeJenjang'] ?? '')));

        return $query->where(function (Builder $nested) use ($activeSekolahId, $activeJenjang): void {
            $sekolahCol = $nested->qualifyColumn('akademik_master_sekolah_id');
            $unitCol = $nested->qualifyColumn('unit');

            $nested->where($sekolahCol, $activeSekolahId)
                ->orWhere(function (Builder $global) use ($sekolahCol, $unitCol, $activeJenjang): void {
                    $global->whereNull($sekolahCol)
                        ->where(function (Builder $unitMatch) use ($unitCol, $activeJenjang): void {
                            $unitMatch->whereIn($unitCol, ['Semua Unit', 'SEMUA UNIT', 'Umum', 'UMUM']);
                            if ($activeJenjang !== '') {
                                $unitMatch->orWhereIn($unitCol, $this->buildUnitVariants($activeJenjang));
                            }
                        });
                });
        });
    }

    /**
     * Memvalidasi kepemilikan unit sekolah dan menormalkan payload `akademik_master_sekolah_id` + `unit`.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolvePayloadWithUnitScope(array $data, ?User $user): array
    {
        $rawUnit = trim((string) ($data['unit'] ?? ''));

        if ($user === null) {
            if (strcasecmp($rawUnit, 'Semua Unit') === 0) {
                $data['akademik_master_sekolah_id'] = null;
                $data['unit'] = 'Semua Unit';
            }

            return $data;
        }

        $unitScope = app(UnitScopeService::class);
        $context = $unitScope->resolveContext($user);

        if (strcasecmp($rawUnit, 'Semua Unit') === 0) {
            if (! ($context['isSuperAdmin'] && $context['isAllUnitsMode'])) {
                abort(403, 'Hanya Super Admin mode Semua Unit yang dapat mengelola agenda Global (Semua Unit).');
            }

            $data['akademik_master_sekolah_id'] = null;
            $data['unit'] = 'Semua Unit';

            return $data;
        }

        $resolvedSekolahId = $unitScope->resolveWritableSekolahId(
            $user,
            $data['akademik_master_sekolah_id'] ?? null,
            $rawUnit
        );

        $unitScope->authorizeSekolahId($user, $resolvedSekolahId, $rawUnit);

        if ($resolvedSekolahId !== null) {
            $sekolah = Sekolah::query()->select(['id', 'jenjang_kelas'])->find($resolvedSekolahId);
            if ($sekolah instanceof Sekolah) {
                $data['unit'] = strtoupper(trim((string) $sekolah->jenjang_kelas));
            }
        }

        $data['akademik_master_sekolah_id'] = $resolvedSekolahId;

        return $data;
    }

    /**
     * Menghasilkan variasi kapitalisasi unit agar filter tetap akurat across collation.
     *
     * @return list<string>
     */
    private function buildUnitVariants(string $unit): array
    {
        $trimmed = trim($unit);
        $lower = strtolower($trimmed);

        return array_values(array_unique([
            $trimmed,
            strtoupper($trimmed),
            $lower,
            ucwords($lower),
        ]));
    }
}
