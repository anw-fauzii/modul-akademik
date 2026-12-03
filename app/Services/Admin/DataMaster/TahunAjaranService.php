<?php

namespace App\Services\Admin\DataMaster;

use App\Models\Admin\DataMaster\AnggotaEkstrakurikuler;
use App\Models\Admin\DataMaster\AnggotaJemputan;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\Jemputan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TahunAjaranService
{
    /**
     * Kolom master siswa yang diubah menjadi null saat store atau delete tahun ajaran.
     *
     * @var array<string, null>
     */
    private const array SISWA_RESET_ATTRIBUTES = [
        'akademik_master_kelas_id' => null,
        'karyawan_nipy' => null,
        'akademik_master_ekstrakuler_id' => null,
        'akademik_master_jemputan_id' => null,
    ];

    /**
     * Pemetaan kolom siswa ke model yang terhubung langsung dengan tahun ajaran.
     *
     * @var array<string, class-string<Kelas|Ekstrakurikuler|Jemputan>>
     */
    private const array SISWA_TAHUN_AJARAN_COLUMN_MODELS = [
        'akademik_master_kelas_id' => Kelas::class,
        'akademik_master_ekstrakuler_id' => Ekstrakurikuler::class,
        'akademik_master_jemputan_id' => Jemputan::class,
    ];

    public function getAll(): Collection
    {
        return TahunAjaran::orderBy('nama_tahun_ajaran')->orderBy('semester')->get();
    }

    /**
     * Menyimpan tahun ajaran baru (draft nonaktif) tanpa menghapus penempatan siswa semester yang sedang aktif.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): TahunAjaran
    {
        return TahunAjaran::create($data);
    }

    public function update(TahunAjaran $tahunAjaran, array $data): bool
    {
        return $tahunAjaran->update($data);
    }

    /**
     * Menghapus tahun ajaran dan mereset kolom master siswa yang terkait sebelum cascade delete.
     */
    public function delete(TahunAjaran $tahunAjaran): bool
    {
        if (! $tahunAjaran->exists) {
            return false;
        }

        $tahunAjaranKey = $tahunAjaran->getKey();
        if (! $tahunAjaran->is_active && $tahunAjaranKey === null) {
            return false;
        }

        return DB::transaction(function () use ($tahunAjaran, $tahunAjaranKey): bool {
            // Reset sebelum delete() agar subquery kelas/ekstrakurikuler/jemputan masih terbaca sebelum cascade delete.
            $tahunAjaranId = $tahunAjaran->is_active ? null : (int) $tahunAjaranKey;
            $this->resetSiswaData($tahunAjaranId);

            return (bool) $tahunAjaran->delete();
        });
    }

    public function toggleActive(TahunAjaran $tahunAjaran): bool
    {
        if (! $tahunAjaran->is_active) {
            return DB::transaction(function () use ($tahunAjaran): bool {
                TahunAjaran::query()->update(['is_active' => false]);
                $updated = $tahunAjaran->update(['is_active' => true]);
                $this->syncSiswaFromTahunAjaran((int) $tahunAjaran->getKey());

                return $updated;
            });
        }

        return $tahunAjaran->update(['is_active' => false]);
    }

    /**
     * Menyinkronkan kolom snapshot siswa agar sesuai dengan rombel, ekskul, dan jemputan pada tahun ajaran aktif (bulk & anti-N+1).
     *
     * @return array{kelas_synced: int, ekskul_synced: int, jemputan_synced: int}
     */
    public function syncSiswaFromTahunAjaran(int $tahunAjaranId): array
    {
        if ($tahunAjaranId <= 0) {
            return ['kelas_synced' => 0, 'ekskul_synced' => 0, 'jemputan_synced' => 0];
        }

        $this->resetSiswaData();

        $kelasRows = AnggotaKelas::query()
            ->join('akademik_master_kelas', 'akademik_master_kelas.id', '=', 'akademik_master_anggota_kelas.akademik_master_kelas_id')
            ->select([
                'akademik_master_anggota_kelas.siswa_nis',
                'akademik_master_anggota_kelas.akademik_master_kelas_id',
                'akademik_master_kelas.akademik_master_sekolah_id',
                'akademik_master_kelas.karyawan_nipy',
            ])
            ->where('akademik_master_kelas.akademik_master_tahun_ajaran_id', $tahunAjaranId)
            ->get();

        $kelasSynced = 0;
        $kelasGroups = [];
        foreach ($kelasRows as $row) {
            $nis = trim((string) $row->siswa_nis);
            if ($nis === '') {
                continue;
            }
            $kelasId = (int) $row->akademik_master_kelas_id;
            $sekolahId = $row->akademik_master_sekolah_id !== null ? (int) $row->akademik_master_sekolah_id : null;
            $nipy = filled($row->karyawan_nipy) ? (string) $row->karyawan_nipy : null;
            $groupKey = "{$kelasId}|".($sekolahId ?? 'null').'|'.($nipy ?? 'null');

            if (! isset($kelasGroups[$groupKey])) {
                $kelasGroups[$groupKey] = [
                    'payload' => array_filter([
                        'akademik_master_kelas_id' => $kelasId,
                        'akademik_master_sekolah_id' => $sekolahId,
                        'karyawan_nipy' => $nipy,
                    ], static fn (mixed $v, string $k): bool => $k !== 'akademik_master_sekolah_id' || $v !== null, ARRAY_FILTER_USE_BOTH),
                    'nis' => [],
                ];
            }
            $kelasGroups[$groupKey]['nis'][$nis] = true;
            $kelasSynced++;
        }

        foreach ($kelasGroups as $group) {
            foreach (array_chunk(array_keys($group['nis']), 500) as $nisChunk) {
                Siswa::query()->whereIn('nis', $nisChunk)->update($group['payload']);
            }
        }

        $ekskulRows = AnggotaEkstrakurikuler::query()
            ->join('akademik_master_anggota_kelas', 'akademik_master_anggota_kelas.id', '=', 'akademik_master_anggota_ekstrakuler.anggota_kelas_id')
            ->join('akademik_master_ekstrakuler', 'akademik_master_ekstrakuler.id', '=', 'akademik_master_anggota_ekstrakuler.akademik_master_ekstrakuler_id')
            ->select([
                'akademik_master_anggota_kelas.siswa_nis',
                'akademik_master_anggota_ekstrakuler.akademik_master_ekstrakuler_id',
                'akademik_master_ekstrakuler.sifat',
            ])
            ->where('akademik_master_ekstrakuler.akademik_master_tahun_ajaran_id', $tahunAjaranId)
            ->orderByRaw("CASE WHEN LOWER(COALESCE(akademik_master_ekstrakuler.sifat, '')) = 'pilihan' THEN 0 ELSE 1 END")
            ->orderBy('akademik_master_anggota_ekstrakuler.id')
            ->get();

        $ekskulSynced = $this->syncGroupedSiswaColumn(
            $ekskulRows,
            'akademik_master_ekstrakuler_id',
            'akademik_master_ekstrakuler_id'
        );

        $jemputanRows = AnggotaJemputan::query()
            ->join('akademik_master_anggota_kelas', 'akademik_master_anggota_kelas.id', '=', 'akademik_master_anggota_jemputan.anggota_kelas_id')
            ->join('akademik_master_jemputan', 'akademik_master_jemputan.id', '=', 'akademik_master_anggota_jemputan.akademik_master_jemputan_id')
            ->select([
                'akademik_master_anggota_kelas.siswa_nis',
                'akademik_master_anggota_jemputan.akademik_master_jemputan_id',
            ])
            ->where('akademik_master_jemputan.akademik_master_tahun_ajaran_id', $tahunAjaranId)
            ->orderBy('akademik_master_anggota_jemputan.id')
            ->get();

        $jemputanSynced = $this->syncGroupedSiswaColumn(
            $jemputanRows,
            'akademik_master_jemputan_id',
            'akademik_master_jemputan_id'
        );

        return [
            'kelas_synced' => $kelasSynced,
            'ekskul_synced' => $ekskulSynced,
            'jemputan_synced' => $jemputanSynced,
        ];
    }

    /**
     * Menyinkronkan satu kolom relasi opsional pada tabel siswa secara batch per ID grup (anti-N+1).
     *
     * @param  iterable<int, object>  $rows
     */
    private function syncGroupedSiswaColumn(iterable $rows, string $sourceField, string $targetColumn): int
    {
        $seenNis = [];
        $groupedNis = [];

        foreach ($rows as $row) {
            $nis = trim((string) ($row->siswa_nis ?? ''));
            $targetId = (int) ($row->{$sourceField} ?? 0);
            if ($nis === '' || $targetId <= 0 || isset($seenNis[$nis])) {
                continue;
            }
            $seenNis[$nis] = true;
            $groupedNis[$targetId][] = $nis;
        }

        foreach ($groupedNis as $targetId => $nisList) {
            foreach (array_chunk($nisList, 500) as $nisChunk) {
                Siswa::query()->whereIn('nis', $nisChunk)->update([$targetColumn => $targetId]);
            }
        }

        return count($seenNis);
    }

    /**
     * Mengembalikan daftar atribut siswa yang di-set null.
     *
     * @return array<string, null>
     */
    public function siswaResetAttributes(): array
    {
        return self::SISWA_RESET_ATTRIBUTES;
    }

    /**
     * Menyusun query siswa yang kolom master-nya akan diubah menjadi null.
     *
     * @return Builder<Siswa>
     */
    public function buildSiswaResetQuery(?int $tahunAjaranId = null): Builder
    {
        $query = Siswa::query();

        if ($tahunAjaranId === null) {
            return $query->where(static function (Builder $nonNullQuery): void {
                foreach (array_keys(self::SISWA_RESET_ATTRIBUTES) as $column) {
                    $nonNullQuery->orWhereNotNull($column);
                }
            });
        }

        return $query->where(static function (Builder $scopeQuery) use ($tahunAjaranId): void {
            foreach (self::SISWA_TAHUN_AJARAN_COLUMN_MODELS as $column => $modelClass) {
                $scopeQuery->orWhereIn(
                    $column,
                    $modelClass::query()
                        ->select('id')
                        ->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
                );
            }
        });
    }

    /**
     * Mengubah kolom kelas, wali/pembimbing, ekstrakurikuler, dan jemputan pada tabel siswa menjadi null.
     */
    protected function resetSiswaData(?int $tahunAjaranId = null): void
    {
        $this->buildSiswaResetQuery($tahunAjaranId)
            ->update(self::SISWA_RESET_ATTRIBUTES);
    }
}
