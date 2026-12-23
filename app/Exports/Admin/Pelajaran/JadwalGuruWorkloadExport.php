<?php

namespace App\Exports\Admin\Pelajaran;

use App\Exports\Admin\Presensi\Sheets\PresensiSummaryTableSheet;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;

class JadwalGuruWorkloadExport implements Export, WithMultipleSheets, WithStrictNullComparison
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly array $payload
    ) {}

    /**
     * @return list<PresensiSummaryTableSheet>
     */
    public function sheets(): array
    {
        $teacherWorkload = $this->payload['teacherWorkload'] ?? ['rows' => collect(), 'totals' => []];
        $rows = $teacherWorkload['rows'] ?? collect();
        $totals = $teacherWorkload['totals'] ?? ['guru' => 0, 'mengajar' => 0, 'jp' => 0, 'kelas' => 0, 'hari' => 0];
        $jadwalPelajaran = $this->payload['jadwalPelajaran'] ?? collect();

        $selectedTa = $this->payload['selectedTahunAjaran'] ?? null;
        $selectedKelas = $this->payload['selectedKelas'] ?? null;
        $filters = $this->payload['filters'] ?? [];

        $taLabel = $selectedTa
            ? $selectedTa->nama_tahun_ajaran.' ('.strtoupper((string) $selectedTa->semester).')'
            : 'Semua Tahun Ajaran';
        $unitLabel = ! empty($filters['unit']) ? strtoupper((string) $filters['unit']) : 'Semua Unit';
        $kelasLabel = $selectedKelas
            ? strtoupper((string) $selectedKelas->jenjang_kelas).' - '.$selectedKelas->nama_kelas
            : 'Semua Kelas';
        $printedBy = (string) ($this->payload['printedBy'] ?? 'Admin');
        $printedAt = (string) ($this->payload['printedAt'] ?? now()->format('d/m/Y H:i'));

        $metaRows = [
            ['Tahun Ajaran', $taLabel, 'Unit / Jenjang', $unitLabel, 'Dicetak Oleh', $printedBy],
            ['Cakupan Kelas', $kelasLabel, 'Total Beban', (int) ($totals['guru'] ?? 0).' Guru / '.(int) ($totals['jp'] ?? 0).' JP', 'Waktu Cetak', $printedAt],
        ];

        $summaryRows = [];
        $normalizedRows = match (true) {
            is_array($rows) => array_values($rows),
            $rows instanceof \Traversable => array_values(iterator_to_array($rows)),
            default => [],
        };

        foreach ($normalizedRows as $idx => $row) {
            $summaryRows[] = [
                $idx + 1,
                (string) ($row['nipy'] ?? '-'),
                (string) ($row['nama_guru'] ?? '-'),
                (int) ($row['mengajar_count'] ?? 0),
                (int) ($row['jp_count'] ?? 0),
                (int) ($row['kelas_count'] ?? 0),
                (int) ($row['hari_count'] ?? 0),
                ! empty($row['kelas_names']) ? implode(', ', $row['kelas_names']) : '-',
                ! empty($row['hari_names']) ? implode(', ', $row['hari_names']) : '-',
            ];
        }

        $summaryFooter = count($summaryRows) > 0 ? [
            'TOTAL',
            '',
            (int) ($totals['guru'] ?? 0).' Guru',
            (int) ($totals['mengajar'] ?? 0),
            (int) ($totals['jp'] ?? 0),
            (int) ($totals['kelas'] ?? 0),
            (int) ($totals['hari'] ?? 0),
            '-',
            '-',
        ] : null;

        $detailSlots = [];
        foreach ($jadwalPelajaran as $slot) {
            if (! $slot instanceof JadwalPelajaran || ! $slot->status) {
                continue;
            }
            $nipy = trim((string) ($slot->karyawan_nipy ?? ''));
            if ($nipy === '') {
                continue;
            }
            $detailSlots[] = $slot;
        }

        usort($detailSlots, static function (JadwalPelajaran $a, JadwalPelajaran $b): int {
            $guruA = $a->relationLoaded('guru') && $a->guru ? (string) $a->guru->nama_gelar : (string) $a->karyawan_nipy;
            $guruB = $b->relationLoaded('guru') && $b->guru ? (string) $b->guru->nama_gelar : (string) $b->karyawan_nipy;
            $gCmp = strnatcasecmp($guruA, $guruB);
            if ($gCmp !== 0) {
                return $gCmp;
            }

            $hCmp = ((int) $a->hari) <=> ((int) $b->hari);
            if ($hCmp !== 0) {
                return $hCmp;
            }

            $jamA = $a->relationLoaded('jamPelajaran') && $a->jamPelajaran ? (int) $a->jamPelajaran->jam_ke : (int) $a->akademik_master_jam_pelajaran_id;
            $jamB = $b->relationLoaded('jamPelajaran') && $b->jamPelajaran ? (int) $b->jamPelajaran->jam_ke : (int) $b->akademik_master_jam_pelajaran_id;
            $jCmp = $jamA <=> $jamB;
            if ($jCmp !== 0) {
                return $jCmp;
            }

            $kelasA = $a->relationLoaded('kelas') && $a->kelas ? (string) $a->kelas->nama_kelas : '';
            $kelasB = $b->relationLoaded('kelas') && $b->kelas ? (string) $b->kelas->nama_kelas : '';

            return strnatcasecmp($kelasA, $kelasB);
        });

        $detailRows = [];
        foreach ($detailSlots as $idx => $slot) {
            $guru = $slot->relationLoaded('guru') ? $slot->guru : null;
            $jam = $slot->relationLoaded('jamPelajaran') ? $slot->jamPelajaran : null;
            $kelas = $slot->relationLoaded('kelas') ? $slot->kelas : null;
            $mapel = $slot->relationLoaded('mataPelajaran') ? $slot->mataPelajaran : null;

            $waktu = $jam ? trim((string) ($jam->rentang_jam ?? ($jam->jam_mulai.' - '.$jam->jam_selesai))) : '-';
            $subjectName = $mapel?->nama_mapel ?: ($slot->keterangan_non_mapel ?: '-');

            $detailRows[] = [
                $idx + 1,
                (string) ($slot->karyawan_nipy ?? '-'),
                $guru?->nama_gelar ?: (string) ($slot->karyawan_nipy ?? '-'),
                $slot->hari_label,
                $jam ? 'Jam Ke-'.$jam->jam_ke : '-',
                $waktu !== '' ? $waktu : '-',
                $kelas?->nama_kelas ?: '-',
                $subjectName,
            ];
        }

        return [
            new PresensiSummaryTableSheet(
                sheetTitle: 'Beban Mengajar Guru',
                headingTitle: 'REKAP BEBAN MENGAJAR GURU PER MINGGU - '.$taLabel,
                metaRows: $metaRows,
                headers: ['No', 'NIPY', 'Nama Guru', 'Mengajar', 'JP', 'Kelas', 'Hari', 'Daftar Kelas', 'Daftar Hari'],
                dataRows: $summaryRows,
                footerRow: $summaryFooter,
                emptyMessage: 'Belum ada data jadwal pelajaran aktif yang memiliki guru pada filter ini.',
                freezePane: 'D6',
            ),
            new PresensiSummaryTableSheet(
                sheetTitle: 'Rincian Slot Aktif',
                headingTitle: 'RINCIAN SLOT JADWAL MENGAJAR GURU - '.$taLabel,
                metaRows: $metaRows,
                headers: ['No', 'NIPY', 'Nama Guru', 'Hari', 'Jam Ke', 'Waktu', 'Kelas', 'Mata Pelajaran / Agenda'],
                dataRows: $detailRows,
                footerRow: null,
                emptyMessage: 'Belum ada rincian slot aktif yang memiliki guru.',
                freezePane: 'B6',
            ),
        ];
    }
}
