<?php

namespace App\Services\Admin\Informasi\Concerns;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\User;
use App\Services\Admin\UnitScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

trait ManagesInformasiTahunAjaran
{
    public const string FILTER_TAHUN_AJARAN_ALL = 'all';

    /**
     * Mengambil opsi tahun ajaran dengan kolom minimal untuk dropdown dan filter.
     *
     * @return Collection<int, TahunAjaran>
     */
    protected function getTahunAjaranOptions(): Collection
    {
        return TahunAjaran::query()
            ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
            ->orderByDesc('is_active')
            ->orderByDesc('nama_tahun_ajaran')
            ->orderBy('semester')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Menyiapkan konteks tahun ajaran dan nilai filter efektif halaman daftar (default: tahun ajaran aktif).
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     tahunAjaranOptions: Collection<int, TahunAjaran>,
     *     activeTahunAjaran: ?TahunAjaran,
     *     tahun_ajaran_id: string,
     *     tahun_ajaran_int: ?int
     * }
     */
    protected function resolveTahunAjaranContext(array $input): array
    {
        $tahunAjaranOptions = $this->getTahunAjaranOptions();
        $activeTahunAjaran = $tahunAjaranOptions->firstWhere('is_active', true);
        $tahunAjaranId = $this->resolveTahunAjaranFilter($input, $activeTahunAjaran);

        return [
            'tahunAjaranOptions' => $tahunAjaranOptions,
            'activeTahunAjaran' => $activeTahunAjaran,
            'tahun_ajaran_id' => $tahunAjaranId,
            'tahun_ajaran_int' => $this->resolveIntegerTahunAjaranId($tahunAjaranId),
        ];
    }

    /**
     * Menentukan nilai filter tahun ajaran efektif (default: tahun ajaran aktif, atau 'all').
     *
     * @param  array<string, mixed>  $input
     */
    protected function resolveTahunAjaranFilter(array $input, ?TahunAjaran $activeTahunAjaran): string
    {
        $rawTahunAjaran = array_key_exists('tahun_ajaran_id', $input)
            ? trim((string) $input['tahun_ajaran_id'])
            : '';

        if ($rawTahunAjaran === self::FILTER_TAHUN_AJARAN_ALL) {
            return self::FILTER_TAHUN_AJARAN_ALL;
        }

        if ($rawTahunAjaran !== '' && ctype_digit($rawTahunAjaran) && (int) $rawTahunAjaran > 0) {
            return $rawTahunAjaran;
        }

        if ($activeTahunAjaran !== null) {
            return (string) $activeTahunAjaran->id;
        }

        return self::FILTER_TAHUN_AJARAN_ALL;
    }

    /**
     * Mengonversi nilai filter tahun ajaran menjadi integer ID atau null jika menampilkan semua tahun ajaran.
     */
    protected function resolveIntegerTahunAjaranId(string|int|null $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && $value !== self::FILTER_TAHUN_AJARAN_ALL && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }

    /**
     * Menerapkan scope wajib jenis siswa serta filter opsional tahun ajaran pada query informasi.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applyTahunAjaranAndSiswaScope(Builder $query, ?int $tahunAjaranId): Builder
    {
        return $query
            ->forSiswa()
            ->when(
                $tahunAjaranId !== null,
                static fn (Builder $scoped) => $scoped->where(
                    $scoped->qualifyColumn('akademik_master_tahun_ajaran_id'),
                    $tahunAjaranId
                )
            );
    }

    /**
     * Menyimpan record informasi baru dengan memaksa kolom jenis bernilai siswa.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>  $data
     * @return TModel
     */
    protected function storeSiswaRecord(string $modelClass, array $data): Model
    {
        return $modelClass::query()->create([
            ...$data,
            'jenis' => $modelClass::JENIS_SISWA,
        ]);
    }

    /**
     * Memperbarui record informasi dengan mempertahankan kolom jenis bernilai siswa.
     *
     * @param  array<string, mixed>  $data
     */
    protected function updateSiswaRecord(Model $model, array $data): bool
    {
        return $model->update([
            ...$data,
            'jenis' => $model::JENIS_SISWA,
        ]);
    }

    /**
     * Menyaring query informasi berdasarkan sekolah aktif user sambil tetap menampilkan entri Global (`Semua Unit`).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applyInformasiUserUnitScope(Builder $query, ?User $user): Builder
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
                            $unitMatch->whereIn($unitCol, ['Semua Unit', 'SEMUA UNIT', 'Umum', 'UMUM'])
                                ->orWhereNull($unitCol)
                                ->orWhere($unitCol, '');
                            if ($activeJenjang !== '') {
                                $unitMatch->orWhereIn($unitCol, $this->buildInformasiUnitVariants($activeJenjang));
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
    protected function resolveInformasiPayloadWithUnitScope(array $data, ?User $user, string $defaultUnit = 'Semua Unit'): array
    {
        $rawUnit = trim((string) ($data['unit'] ?? ''));
        if ($rawUnit === '') {
            $rawUnit = $defaultUnit;
            $data['unit'] = $rawUnit;
        }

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
                abort(403, 'Hanya Super Admin mode Semua Unit yang dapat mengelola data Global (Semua Unit).');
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
     * Menghasilkan variasi kapitalisasi label unit agar filter konsisten.
     *
     * @return list<string>
     */
    protected function buildInformasiUnitVariants(string $unit): array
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

    /**
     * Menentukan opsi filter unit untuk halaman indeks sesuai konteks user aktif.
     *
     * @param  list<string>  $allUnits
     * @return list<string>
     */
    protected function resolveInformasiIndexUnitOptions(?User $user, array $allUnits): array
    {
        $context = app(UnitScopeService::class)->resolveContext($user);

        return match (true) {
            ($context['activeSekolahId'] ?? null) === UnitScopeService::EMPTY_SCOPE_SENTINEL => [],
            ($context['activeJenjang'] ?? null) !== null => array_values(array_unique(['Semua Unit', (string) $context['activeJenjang']])),
            default => $allUnits,
        };
    }

    /**
     * Menentukan opsi sekolah dan unit untuk form tambah/ubah informasi sesuai konteks user aktif.
     *
     * @param  list<string>  $allUnits
     * @return array{
     *     unitOptions: list<string>,
     *     sekolahOptions: Collection<int, Sekolah>,
     *     activeSekolahId: ?int,
     *     canCreateGlobalUnit: bool
     * }
     */
    protected function resolveInformasiFormUnitContext(?User $user, array $allUnits): array
    {
        $unitScope = app(UnitScopeService::class);
        $context = $unitScope->resolveContext($user);
        $canCreateGlobalUnit = $user === null || ($context['isSuperAdmin'] && $context['isAllUnitsMode']);
        $unitOptions = match (true) {
            ($context['activeSekolahId'] ?? null) === UnitScopeService::EMPTY_SCOPE_SENTINEL => [],
            $canCreateGlobalUnit => $allUnits,
            ($context['activeJenjang'] ?? null) !== null => [(string) $context['activeJenjang']],
            default => $allUnits,
        };

        return [
            'unitOptions' => $unitOptions,
            'sekolahOptions' => $unitScope->getSelectableSchools($user),
            'activeSekolahId' => $context['activeSekolahId'] ?? null,
            'canCreateGlobalUnit' => $canCreateGlobalUnit,
        ];
    }
}
