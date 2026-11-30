<?php

namespace App\Services\Admin\Informasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Informasi\Pengumuman;
use App\Models\User;
use App\Services\Admin\Informasi\Concerns\ManagesInformasiTahunAjaran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PengumumanService
{
    use ManagesInformasiTahunAjaran;

    /**
     * Membangun query daftar pengumuman beserta eager loading relasi untuk mencegah N+1.
     *
     * @param  array{
     *     tahun_ajaran_id?: string|int|null,
     *     unit?: string|null,
     *     search?: string|null
     * }  $filters
     * @return Builder<Pengumuman>
     */
    public function buildIndexQuery(array $filters = [], ?User $user = null): Builder
    {
        $tahunAjaranId = $this->resolveIntegerTahunAjaranId($filters['tahun_ajaran_id'] ?? null);
        $unit = trim((string) ($filters['unit'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));

        $query = Pengumuman::query()
            ->select([
                'id',
                'akademik_master_tahun_ajaran_id',
                'unit',
                'akademik_master_sekolah_id',
                'judul',
                'isi',
                'jenis',
                'created_at',
            ])
            ->withMasterRelations()
            ->with(['sekolah:id,kode_unit,jenjang_kelas,nama_sekolah'])
            ->orderedLatest();

        return $this->applyScopeFilters($query, $tahunAjaranId, $unit, $search, $user);
    }

    /**
     * Mengambil semua data pengumuman sesuai filter opsional tanpa N+1.
     *
     * @param  array{
     *     tahun_ajaran_id?: string|int|null,
     *     unit?: string|null,
     *     search?: string|null
     * }  $filters
     * @return Collection<int, Pengumuman>
     */
    public function getAll(array $filters = [], ?User $user = null): Collection
    {
        return $this->buildIndexQuery($filters, $user)->get();
    }

    /**
     * Mengambil data lengkap halaman indeks pengumuman: default tahun ajaran aktif, filter unit, pencarian judul/isi, dan ringkasan total.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     pengumuman: Collection<int, Pengumuman>,
     *     totalPengumuman: int,
     *     filters: array{tahun_ajaran_id: string, unit: string, search: string},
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
            'search' => trim((string) ($input['search'] ?? '')),
        ];

        $pengumuman = $this->getAll($filters, $user);
        $totalPengumuman = $filters['search'] === '' && $filters['unit'] === ''
            ? $pengumuman->count()
            : $this->countForTahunAjaran($context['tahun_ajaran_int'], $user);

        return [
            'pengumuman' => $pengumuman,
            'totalPengumuman' => $totalPengumuman,
            'filters' => $filters,
            'tahunAjaranOptions' => $context['tahunAjaranOptions'],
            'activeTahunAjaran' => $context['activeTahunAjaran'],
            'unitOptions' => $this->resolveInformasiIndexUnitOptions($user, Pengumuman::UNIT_OPTIONS),
        ];
    }

    /**
     * Mengambil daftar opsi dropdown untuk form tambah dan edit pengumuman.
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
            ...$this->resolveInformasiFormUnitContext($user, Pengumuman::UNIT_OPTIONS),
        ];
    }

    /**
     * Menyimpan data pengumuman baru (otomatis bertipe siswa pada aplikasi akademik).
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $user = null): Pengumuman
    {
        return $this->storeSiswaRecord(
            Pengumuman::class,
            $this->resolveInformasiPayloadWithUnitScope($data, $user, 'Semua Unit')
        );
    }

    /**
     * Memperbarui data pengumuman (tetap bertipe siswa pada aplikasi akademik).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Pengumuman $pengumuman, array $data, ?User $user = null): bool
    {
        return $this->updateSiswaRecord(
            $pengumuman,
            $this->resolveInformasiPayloadWithUnitScope($data, $user, 'Semua Unit')
        );
    }

    /**
     * Menghapus data pengumuman.
     */
    public function delete(Pengumuman $pengumuman): bool
    {
        return (bool) $pengumuman->delete();
    }

    /**
     * Menghitung total pengumuman siswa pada cakupan tahun ajaran & unit user terpilih.
     */
    private function countForTahunAjaran(?int $tahunAjaranId, ?User $user = null): int
    {
        return $this->applyScopeFilters(Pengumuman::query(), $tahunAjaranId, '', '', $user)->count();
    }

    /**
     * Menerapkan filter tahun ajaran, unit, scope user, dan kata kunci judul/isi secara konsisten.
     *
     * @param  Builder<Pengumuman>  $query
     * @return Builder<Pengumuman>
     */
    private function applyScopeFilters(
        Builder $query,
        ?int $tahunAjaranId,
        string $unit = '',
        string $search = '',
        ?User $user = null
    ): Builder {
        return $this->applyTahunAjaranAndSiswaScope($query, $tahunAjaranId)
            ->when(
                $user !== null,
                fn (Builder $scoped) => $this->applyInformasiUserUnitScope($scoped, $user)
            )
            ->when($unit !== '', function (Builder $scoped) use ($unit): void {
                $variants = $this->buildInformasiUnitVariants($unit);
                $scoped->whereIn($scoped->qualifyColumn('unit'), $variants);
            })
            ->when($search !== '', static function (Builder $scoped) use ($search): void {
                $escaped = addcslashes($search, '%_\\');
                $likePattern = '%'.$escaped.'%';

                $scoped->where(static function (Builder $nested) use ($likePattern): void {
                    $nested->where($nested->qualifyColumn('judul'), 'like', $likePattern)
                        ->orWhere($nested->qualifyColumn('isi'), 'like', $likePattern);
                });
            });
    }
}
