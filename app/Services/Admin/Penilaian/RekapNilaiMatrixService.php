<?php

namespace App\Services\Admin\Penilaian;

use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\Penilaian\Kkm;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\Admin\Penilaian\RekapMapel;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Helper bersama untuk menyusun matriks nilai rapor mapel & peringkat kelas (DRY untuk Leger & Perkembangan Siswa).
 */
class RekapNilaiMatrixService
{
    public function normalizePeriode(mixed $value): string
    {
        return strtolower(trim((string) $value)) === PeriodeTp::PERIODE_SEMESTER
            ? PeriodeTp::PERIODE_SEMESTER
            : PeriodeTp::PERIODE_MID;
    }

    /**
     * Memuat daftar mata pelajaran aktif jenjang SD terurut sesuai urutan rapor.
     *
     * @return EloquentCollection<int, MataPelajaran>
     */
    public function getActiveSdMapels(bool $withKelompok = false): EloquentCollection
    {
        $columns = $withKelompok
            ? ['id', 'akademik_pelajaran_kelompok_pelajaran_id', 'singkatan', 'nama_mata_pelajaran', 'sifat', 'urutan']
            : ['id', 'singkatan', 'nama_mata_pelajaran', 'sifat', 'urutan'];

        $query = MataPelajaran::query()
            ->select($columns)
            ->where('unit', Kkm::TARGET_UNIT)
            ->where('status', true);

        if ($withKelompok) {
            $query->with(['kelompokPelajaran:id,kode,kelompok,urutan']);
        }

        return $query->ordered()->get();
    }

    /**
     * Memuat lookup RekapMapel terindeks "{anggota_kelas_id}:{mata_pelajaran_id}".
     *
     * @param  list<int>  $anggotaIds
     * @param  list<int>|null  $mapelIds
     * @return array<string, RekapMapel>
     */
    public function loadRekapLookup(
        int $tahunAjaranId,
        array $anggotaIds,
        string $periode,
        ?array $mapelIds = null
    ): array {
        if ($anggotaIds === []) {
            return [];
        }

        if ($mapelIds !== null && $mapelIds === []) {
            return [];
        }

        $rekapRows = RekapMapel::query()
            ->select([
                'id',
                'akademik_pelajaran_mata_pelajaran_id',
                'anggota_kelas_id',
                'nilai_akhir_rapor',
                'predikat_rapor',
                'tuntas_kkm',
            ])
            ->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->when(
                $mapelIds !== null,
                static fn ($q) => $q->whereIn('akademik_pelajaran_mata_pelajaran_id', $mapelIds)
            )
            ->where('periode', $periode)
            ->whereNotNull('nilai_akhir_rapor')
            ->get();

        $lookup = [];
        foreach ($rekapRows as $rekap) {
            $lookup["{$rekap->anggota_kelas_id}:{$rekap->akademik_pelajaran_mata_pelajaran_id}"] = $rekap;
        }

        return $lookup;
    }

    /**
     * Merangkum sel nilai per mapel dan agregat nilai rapor untuk 1 anggota kelas.
     *
     * @param  iterable<int, MataPelajaran>  $mapels
     * @param  array<string, RekapMapel>  $rekapLookup
     * @return array{
     *     cells: array<int, array{nilai: float|null, predikat: string|null, tuntas: bool|null}>,
     *     scored_values: list<float>,
     *     jumlah_nilai: float|null,
     *     rata_rapor: float|null,
     *     scored_count: int,
     *     tuntas_count: int,
     *     belum_tuntas_count: int
     * }
     */
    public function buildStudentScoreSummary(
        iterable $mapels,
        array $rekapLookup,
        int $anggotaId,
        int $precision = 2
    ): array {
        $cells = [];
        $scoredValues = [];
        $jumlahNilai = 0.0;
        $scoredCount = 0;
        $tuntasCount = 0;
        $belumTuntasCount = 0;

        foreach ($mapels as $mp) {
            $rekap = $rekapLookup["{$anggotaId}:{$mp->id}"] ?? null;
            $nilai = $rekap?->nilai_akhir_rapor !== null ? (float) $rekap->nilai_akhir_rapor : null;
            $tuntas = $rekap?->tuntas_kkm;

            $cells[$mp->id] = [
                'nilai' => $nilai,
                'predikat' => $rekap?->predikat_rapor,
                'tuntas' => $tuntas,
            ];

            if ($nilai !== null) {
                $scoredValues[] = $nilai;
                $jumlahNilai += $nilai;
                $scoredCount++;

                if ($tuntas === true) {
                    $tuntasCount++;
                } elseif ($tuntas === false) {
                    $belumTuntasCount++;
                }
            }
        }

        return [
            'cells' => $cells,
            'scored_values' => $scoredValues,
            'jumlah_nilai' => $scoredCount > 0 ? round($jumlahNilai, 1) : null,
            'rata_rapor' => $scoredCount > 0 ? round($jumlahNilai / $scoredCount, $precision) : null,
            'scored_count' => $scoredCount,
            'tuntas_count' => $tuntasCount,
            'belum_tuntas_count' => $belumTuntasCount,
        ];
    }

    /**
     * Memberikan peringkat kelas (tie-safe) berdasarkan rata_rapor tertinggi lalu jumlah_nilai tertinggi.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function assignClassRanks(array $rows): array
    {
        $rankedIndices = [];
        foreach ($rows as $idx => $row) {
            $rows[$idx]['rank'] = null;
            if (($row['rata_rapor'] ?? null) !== null) {
                $rankedIndices[$idx] = [
                    (float) $row['rata_rapor'],
                    (float) ($row['jumlah_nilai'] ?? 0.0),
                ];
            }
        }

        uasort($rankedIndices, static function (array $a, array $b): int {
            $cmp = $b[0] <=> $a[0];

            return $cmp !== 0 ? $cmp : ($b[1] <=> $a[1]);
        });

        $rankNum = 0;
        $prevPair = null;
        $position = 0;
        foreach ($rankedIndices as $idx => $pair) {
            $position++;
            if ($prevPair === null || $prevPair[0] !== $pair[0] || $prevPair[1] !== $pair[1]) {
                $rankNum = $position;
                $prevPair = $pair;
            }
            $rows[$idx]['rank'] = $rankNum;
        }

        return $rows;
    }
}

