<?php

namespace App\Exports\Admin\Presensi;

use App\Exports\Admin\Presensi\Concerns\FormatsPresensiExportSheet;
use App\Exports\Admin\Presensi\Sheets\PresensiSummaryTableSheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;

class PresensiTahunanExport implements Export, WithMultipleSheets, WithStrictNullComparison
{
    use FormatsPresensiExportSheet;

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
        $selectedKelas = $this->payload['selectedKelas'] ?? null;
        $sekolah = $this->payload['sekolah'] ?? null;
        $period = $this->payload['period'] ?? [];
        $summary = $this->payload['summary'] ?? [];
        $filters = $this->payload['filters'] ?? [];
        $monthlyRows = $this->payload['monthlyRows'] ?? [];
        $studentRows = $this->payload['studentRows'] ?? [];
        $classRows = $this->payload['classRows'] ?? [];
        $semesterRows = $this->payload['semesterRows'] ?? [];
        $jenjangRows = $this->payload['jenjangRows'] ?? [];

        $namaSekolah = $sekolah?->nama_sekolah ?: ($selectedKelas?->jenjang_kelas
            ? strtoupper((string) $selectedKelas->jenjang_kelas).' Prima Insani'
            : 'Yayasan Prima Insani');
        $periodLabel = (string) ($period['label'] ?? 'Statistik Tahunan');
        $scopeLabel = $selectedKelas
            ? $selectedKelas->jenjang_kelas.' - '.$selectedKelas->nama_kelas
            : (! empty($filters['jenjang']) ? 'Jenjang '.$filters['jenjang'] : 'Seluruh Kelas');
        $hariEfektif = (int) ($period['weekdays_count'] ?? 0).' hari';

        $commonMeta = [
            ['Unit / Sekolah', ": {$namaSekolah}", '', 'Periode', ": {$periodLabel}"],
            ['Cakupan', ": {$scopeLabel}", '', 'Hari Sekolah', ": {$hariEfektif}"],
        ];

        $sheets = [];

        // Sheet 1: Ringkasan Bulanan
        $monthlyFormatted = [];
        foreach ($monthlyRows as $index => $mRow) {
            $counts = $mRow['counts'] ?? [];
            $monthlyFormatted[] = [
                $index + 1,
                (string) ($mRow['label'] ?? $mRow['bulan'] ?? '-'),
                (int) ($mRow['weekdays_count'] ?? 0),
                ...$this->buildAttendanceMetricCells($counts, includeLateMinutes: true, includePredikat: false),
            ];
        }

        $sheets[] = new PresensiSummaryTableSheet(
            sheetTitle: 'Ringkasan Bulanan',
            headingTitle: 'STATISTIK PRESENSI TAHUNAN - RINGKASAN BULANAN',
            metaRows: $commonMeta,
            headers: ['No', 'Bulan', 'Hari Efektif', 'Hadir (H)', 'Telat (T)', 'Izin (I)', 'Sakit (S)', 'Alpa (A)', 'Total Catatan', 'Telat (Menit)', '% Kehadiran', '% Keterlambatan'],
            dataRows: $monthlyFormatted,
            footerRow: [
                'Total Periode',
                '',
                (int) ($period['weekdays_count'] ?? 0),
                ...$this->buildAttendanceMetricCells($summary, includeLateMinutes: true, includePredikat: false),
            ],
            emptyMessage: 'Belum ada data presensi bulanan pada filter ini.',
            freezePane: 'C6'
        );

        // Sheet 2: Rincian Siswa (jika class_detail) atau Per Kelas (jika all_classes)
        if ($selectedKelas !== null) {
            $studentFormatted = [];
            foreach ($studentRows as $index => $row) {
                $studentFormatted[] = $this->buildStudentRekapRow($index + 1, $row);
            }

            $sheets[] = new PresensiSummaryTableSheet(
                sheetTitle: 'Rincian Siswa',
                headingTitle: 'STATISTIK PRESENSI TAHUNAN - PER SISWA',
                metaRows: $commonMeta,
                headers: ['No', 'NIS', 'Nama Siswa', 'L/P', 'Hadir (H)', 'Telat (T)', 'Izin (I)', 'Sakit (S)', 'Alpa (A)', 'Total Catatan', 'Telat (Menit)', '% Kehadiran', '% Keterlambatan', 'Predikat'],
                dataRows: $studentFormatted,
                footerRow: [
                    'Total Kelas ('.count($studentRows).' Siswa)',
                    '',
                    '',
                    '',
                    ...$this->buildAttendanceMetricCells($summary),
                ],
                emptyMessage: 'Belum ada siswa terdaftar di kelas ini.',
                freezePane: 'D6'
            );
        } else {
            $classFormatted = [];
            foreach ($classRows as $index => $row) {
                $classFormatted[] = $this->buildClassRekapRow($index + 1, $row);
            }

            $sheets[] = new PresensiSummaryTableSheet(
                sheetTitle: 'Per Kelas',
                headingTitle: 'STATISTIK PRESENSI TAHUNAN - PER KELAS',
                metaRows: $commonMeta,
                headers: ['No', 'Kelas', 'Jenjang', 'Tahun Ajaran', 'Wali Kelas', 'Jml Siswa', 'Hadir (H)', 'Telat (T)', 'Izin (I)', 'Sakit (S)', 'Alpa (A)', 'Total Catatan', 'Telat (Menit)', '% Kehadiran', '% Keterlambatan', 'Predikat'],
                dataRows: $classFormatted,
                footerRow: [
                    'Total Keseluruhan ('.count($classRows).' Kelas)',
                    '',
                    '',
                    '',
                    '',
                    (int) ($summary['siswa'] ?? 0),
                    ...$this->buildAttendanceMetricCells($summary),
                ],
                emptyMessage: 'Belum ada data kelas pada filter ini.',
                freezePane: 'C6'
            );

            if ($semesterRows !== []) {
                $semFormatted = [];
                foreach ($semesterRows as $index => $sRow) {
                    $counts = $sRow['counts'] ?? [];
                    $semFormatted[] = [
                        $index + 1,
                        (string) ($sRow['semester_label'] ?? '-'),
                        (int) ($sRow['kelas_count'] ?? 0),
                        (int) ($sRow['siswa_count'] ?? 0),
                        ...$this->buildAttendanceMetricCells($counts),
                    ];
                }

                $sheets[] = new PresensiSummaryTableSheet(
                    sheetTitle: 'Per Semester',
                    headingTitle: 'STATISTIK PRESENSI TAHUNAN - PER SEMESTER',
                    metaRows: $commonMeta,
                    headers: ['No', 'Semester', 'Jml Kelas', 'Jml Siswa', 'Hadir (H)', 'Telat (T)', 'Izin (I)', 'Sakit (S)', 'Alpa (A)', 'Total Catatan', 'Telat (Menit)', '% Kehadiran', '% Keterlambatan', 'Predikat'],
                    dataRows: $semFormatted,
                    footerRow: null,
                    freezePane: 'C6'
                );
            }

            if ($jenjangRows !== []) {
                $jenFormatted = [];
                foreach ($jenjangRows as $index => $jRow) {
                    $counts = $jRow['counts'] ?? [];
                    $jenFormatted[] = [
                        $index + 1,
                        (string) ($jRow['jenjang'] ?? '-'),
                        (int) ($jRow['kelas_count'] ?? 0),
                        (int) ($jRow['siswa_count'] ?? 0),
                        ...$this->buildAttendanceMetricCells($counts),
                    ];
                }

                $sheets[] = new PresensiSummaryTableSheet(
                    sheetTitle: 'Per Jenjang',
                    headingTitle: 'STATISTIK PRESENSI TAHUNAN - PER JENJANG',
                    metaRows: $commonMeta,
                    headers: ['No', 'Jenjang', 'Jml Kelas', 'Jml Siswa', 'Hadir (H)', 'Telat (T)', 'Izin (I)', 'Sakit (S)', 'Alpa (A)', 'Total Catatan', 'Telat (Menit)', '% Kehadiran', '% Keterlambatan', 'Predikat'],
                    dataRows: $jenFormatted,
                    footerRow: null,
                    freezePane: 'C6'
                );
            }
        }

        return $sheets;
    }
}

