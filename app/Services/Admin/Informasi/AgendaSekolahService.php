<?php

namespace App\Services\Admin\Informasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Informasi\AgendaSekolah;
use App\Models\User;
use App\Services\Admin\Informasi\Concerns\ManagesInformasiTahunAjaran;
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

        return [
            'agendaSekolah' => $this->getAll($filters, $user),
            'unitSummary' => $this->getUnitStatistics($context['tahun_ajaran_int'], $user),
            'filters' => $filters,
            'tahunAjaranOptions' => $context['tahunAjaranOptions'],
            'activeTahunAjaran' => $context['activeTahunAjaran'],
            'unitOptions' => $this->resolveInformasiIndexUnitOptions($user, AgendaSekolah::UNIT_OPTIONS),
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
        return [
            'tahunAjaran' => $this->getTahunAjaranOptions(),
            ...$this->resolveInformasiFormUnitContext($user, AgendaSekolah::UNIT_OPTIONS),
        ];
    }

    /**
     * Menyimpan data agenda sekolah baru (otomatis bertipe siswa pada aplikasi akademik).
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $user = null): AgendaSekolah
    {
        return $this->storeSiswaRecord(AgendaSekolah::class, $this->resolveInformasiPayloadWithUnitScope($data, $user, 'Semua Unit'));
    }

    /**
     * Memperbarui data agenda sekolah (otomatis mempertahankan tipe siswa).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(AgendaSekolah $agendaSekolah, array $data, ?User $user = null): bool
    {
        return $this->updateSiswaRecord($agendaSekolah, $this->resolveInformasiPayloadWithUnitScope($data, $user, 'Semua Unit'));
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
                fn (Builder $scoped) => $this->applyInformasiUserUnitScope($scoped, $user)
            )
            ->when($unit !== '', function (Builder $scoped) use ($unit): void {
                $variants = $this->buildInformasiUnitVariants($unit);
                $scoped->whereIn($scoped->qualifyColumn('unit'), $variants);
            });
    }
}
