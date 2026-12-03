<?php

namespace App\Exports\Admin\Presensi\Concerns;

use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Helper bersama (DRY) untuk memformat baris, kolom metrik, judul sheet, dan styling Excel Presensi.
 */
trait FormatsPresensiExportSheet
{
    protected function sanitizeSheetTitle(string $title, string $fallback = 'Presensi'): string
    {
        $cleaned = preg_replace('/[\\\\\\/\\?\\*\\:\\[\\]]/', ' ', trim($title)) ?? $fallback;
        $cleaned = trim((string) preg_replace('/\s+/', ' ', $cleaned));

        return Str::limit($cleaned !== '' ? $cleaned : $fallback, 31, '');
    }

    /**
     * Kolom metrik standar dari array counts final milik PresensiSiswaService.
     *
     * @param  array<string, mixed>  $counts
     * @return list<int|float|string>
     */
    protected function buildAttendanceMetricCells(array $counts, bool $includeLateMinutes = true, bool $includePredikat = true): array
    {
        $cells = [
            (int) ($counts['hadir'] ?? 0),
            (int) ($counts['terlambat'] ?? 0),
            (int) ($counts['izin'] ?? 0),
            (int) ($counts['sakit'] ?? 0),
            (int) ($counts['alpa'] ?? 0),
            (int) ($counts['total_catatan'] ?? 0),
        ];

        if ($includeLateMinutes) {
            $cells[] = (int) ($counts['total_telat_menit'] ?? 0);
        }

        $cells[] = round((float) ($counts['persentase_hadir'] ?? 0), 1);
        $cells[] = round((float) ($counts['persentase_terlambat'] ?? 0), 1);

        if ($includePredikat) {
            $cells[] = (string) ($counts['predikat']['label'] ?? '-');
        }

        return $cells;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<int|float|string>
     */
    protected function buildStudentRekapRow(int $no, array $row): array
    {
        $anggota = $row['anggota'];
        $siswa = $anggota->siswa;
        $counts = $row['counts'] ?? [];

        return [
            $no,
            (string) ($anggota->siswa_nis ?? '-'),
            (string) ($siswa?->nama_lengkap ?? '-'),
            (string) ($siswa?->jenis_kelamin ?: '-'),
            ...$this->buildAttendanceMetricCells($counts),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<int|float|string>
     */
    protected function buildClassRekapRow(int $no, array $row): array
    {
        $kelas = $row['kelas'];
        $counts = $row['counts'] ?? [];
        $ta = $kelas->relationLoaded('tahunAjaran') && $kelas->tahunAjaran
            ? trim((string) $kelas->tahunAjaran->nama_tahun_ajaran).' ('.strtoupper((string) $kelas->tahunAjaran->semester).')'
            : '-';
        $wali = $kelas->relationLoaded('waliKelas') && $kelas->waliKelas
            ? (string) $kelas->waliKelas->nama_gelar
            : (string) ($kelas->karyawan_nipy ?: '-');

        return [
            $no,
            (string) ($kelas->nama_kelas ?? '-'),
            strtoupper((string) ($kelas->jenjang_kelas ?? '-')),
            $ta,
            $wali,
            (int) ($row['siswa_count'] ?? 0),
            ...$this->buildAttendanceMetricCells($counts),
        ];
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    protected function applyPresensiTableStyles(
        Worksheet $sheet,
        int $headerRow,
        int $columnCount,
        int $lastRow,
        bool $hasRows,
        bool $hasFooter = true,
        string $freezePane = 'A6'
    ): array {
        $colCount = max(1, $columnCount);
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $safeLastRow = max($headerRow, $lastRow);

        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getRowDimension($headerRow)->setRowHeight(26);
        $sheet->freezePane($freezePane);

        $styles = [
            1 => [
                'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '0F172A']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ],
            'A2:A3' => ['font' => ['bold' => true, 'color' => ['rgb' => '334155']]],
            'D2:D3' => ['font' => ['bold' => true, 'color' => ['rgb' => '334155']]],
            "A{$headerRow}:{$lastCol}{$headerRow}" => [
                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1E293B'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
            ],
            "A{$headerRow}:{$lastCol}{$safeLastRow}" => [
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'CBD5E1'],
                    ],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ],
        ];

        $dataStart = $headerRow + 1;
        $dataEnd = $hasFooter ? ($safeLastRow - 1) : $safeLastRow;

        if ($hasRows && $dataEnd >= $dataStart) {
            for ($rowNum = $dataStart; $rowNum <= $dataEnd; $rowNum++) {
                if ($rowNum % 2 === 0) {
                    $styles["A{$rowNum}:{$lastCol}{$rowNum}"] = [
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['rgb' => 'F8FAFC'],
                        ],
                    ];
                }
            }

            if ($hasFooter && $safeLastRow > $headerRow) {
                $styles["A{$safeLastRow}:{$lastCol}{$safeLastRow}"] = [
                    'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'E2E8F0'],
                    ],
                ];
            }
        }

        return $styles;
    }
}

