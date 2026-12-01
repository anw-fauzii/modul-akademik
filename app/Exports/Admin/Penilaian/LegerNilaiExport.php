<?php

namespace App\Exports\Admin\Penilaian;

use App\Models\Admin\Penilaian\KeputusanKenaikanKelas;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LegerNilaiExport implements Export, FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
{
    private const int HEADER_ROW = 5;

    private int $columnCount = 1;

    private int $lastRow = self::HEADER_ROW;

    private bool $hasRows = false;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly array $payload
    ) {}

    /**
     * @return list<list<int|float|string|null>>
     */
    public function array(): array
    {
        $kelas = $this->payload['kelas'];
        $tahunAjaran = $this->payload['tahunAjaran'] ?? null;
        $sekolah = $this->payload['sekolah'] ?? null;
        $periodeLabel = (string) ($this->payload['periodeLabel'] ?? '-');
        $isSd = (bool) ($this->payload['isSd'] ?? false);
        $showKeputusan = (bool) ($this->payload['showKeputusan'] ?? false);
        $mapels = $this->payload['mapels'] ?? collect();
        $rows = $this->payload['rows'] ?? [];

        $namaSekolah = $sekolah?->nama_sekolah ?: (strtoupper((string) $kelas->jenjang_kelas).' Prima Insani');
        $taLabel = $tahunAjaran?->nama_tahun_ajaran ?? '-';
        $waliNama = $kelas->relationLoaded('waliKelas') && $kelas->waliKelas
            ? $kelas->waliKelas->nama_gelar
            : ($kelas->karyawan_nipy ?: '-');

        $headers = $this->buildHeaders($mapels, $isSd, $showKeputusan);
        $this->columnCount = count($headers);

        $sheetRows = [
            ['LEGER NILAI & REKAP RAPOR ('.strtoupper($periodeLabel).')'],
            ['Sekolah / Unit', ": {$namaSekolah}", '', 'Tahun Ajaran', ": {$taLabel}"],
            ['Kelas / Wali Kelas', ": {$kelas->nama_kelas} ({$waliNama})", '', 'Periode', ": {$periodeLabel}"],
            [],
            $headers,
        ];

        $this->hasRows = $rows !== [];

        if ($this->hasRows) {
            foreach ($rows as $index => $row) {
                $sheetRows[] = $this->buildStudentRow($index + 1, $row, $mapels, $isSd, $showKeputusan);
            }

            $sheetRows[] = $this->buildFooterRow($rows, $mapels, $isSd, $showKeputusan);
        } else {
            $sheetRows[] = ['Belum ada siswa terdaftar di kelas ini.'];
        }

        $this->lastRow = count($sheetRows);

        return $sheetRows;
    }

    public function title(): string
    {
        $kelasName = trim((string) ($this->payload['kelas']->nama_kelas ?? 'Kelas'));
        $cleaned = preg_replace('/[\\\\\\/\\?\\*\\:\\[\\]]/', ' ', $kelasName) ?? 'Kelas';
        $cleaned = trim((string) preg_replace('/\s+/', ' ', $cleaned));

        return Str::limit('Leger '.($cleaned !== '' ? $cleaned : 'Kelas'), 31, '');
    }

    /**
     * @return array<int|string, array<string, mixed>>|null
     */
    public function styles(Worksheet $sheet): ?array
    {
        $colCount = max(1, $this->columnCount);
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $headerRow = self::HEADER_ROW;
        $lastRow = max($headerRow, $this->lastRow);

        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getRowDimension($headerRow)->setRowHeight(26);
        $sheet->freezePane('D6');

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
            "A{$headerRow}:{$lastCol}{$lastRow}" => [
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
        if ($this->hasRows && $lastRow > $dataStart) {
            $dataEnd = $lastRow - 1;
            $styles["A{$dataStart}:B{$dataEnd}"] = [
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ];
            $styles["D{$dataStart}:D{$dataEnd}"] = [
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ];

            $isSd = (bool) ($this->payload['isSd'] ?? false);
            $mapelCount = $isSd ? ($this->payload['mapels'] ?? collect())->count() : 0;

            if ($isSd) {
                $scoreStartCol = Coordinate::stringFromColumnIndex(5);
                $scoreEndCol = Coordinate::stringFromColumnIndex(4 + $mapelCount + 4);
                $styles["{$scoreStartCol}{$dataStart}:{$scoreEndCol}{$dataEnd}"] = [
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ];
            }

            $absStartIndex = 5 + ($isSd ? $mapelCount + 4 : 0) + 2;
            $absStartCol = Coordinate::stringFromColumnIndex($absStartIndex);
            $absEndCol = Coordinate::stringFromColumnIndex($absStartIndex + 2);
            $styles["{$absStartCol}{$dataStart}:{$absEndCol}{$dataEnd}"] = [
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ];

            $styles["A{$lastRow}:{$lastCol}{$lastRow}"] = [
                'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F1F5F9'],
                ],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ];
            $styles["C{$lastRow}"] = [
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
            ];
        }

        return $styles;
    }

    /**
     * @param  Collection<int, mixed>  $mapels
     * @return list<string>
     */
    private function buildHeaders(Collection $mapels, bool $isSd, bool $showKeputusan): array
    {
        $headers = ['No', 'NIS', 'Nama Siswa', 'L/P'];

        if ($isSd) {
            foreach ($mapels as $mp) {
                $label = trim((string) ($mp->singkatan ?: $mp->nama_mata_pelajaran));
                $headers[] = strtoupper($label);
            }

            $headers = array_merge($headers, ['Jumlah', 'Rata-Rata', 'Peringkat', 'Tuntas KKM']);
        }

        $headers = array_merge($headers, ['T2Q (Tahsin/Tahfizh)', 'Ekstrakurikuler', 'S', 'I', 'A']);

        if ($showKeputusan) {
            $headers[] = 'Keputusan';
        }

        return $headers;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, mixed>  $mapels
     * @return list<int|float|string>
     */
    private function buildStudentRow(int $no, array $row, Collection $mapels, bool $isSd, bool $showKeputusan): array
    {
        $siswa = $row['siswa'] ?? null;
        $anggota = $row['anggota'];
        $presensi = $row['presensi'] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];

        $line = [
            $no,
            (string) ($siswa?->nis ?? $anggota->siswa_nis ?? '-'),
            (string) ($siswa?->nama_lengkap ?? $anggota->siswa_nis ?? '-'),
            (string) ($siswa?->jenis_kelamin ?: '-'),
        ];

        if ($isSd) {
            foreach ($mapels as $mp) {
                $nilai = $row['scores_by_mapel'][$mp->id]['nilai'] ?? null;
                $line[] = $nilai !== null ? round((float) $nilai, 1) : '-';
            }

            $line[] = $row['jumlah_nilai'] !== null ? round((float) $row['jumlah_nilai'], 1) : '-';
            $line[] = $row['rata_rapor'] !== null ? round((float) $row['rata_rapor'], 2) : '-';
            $line[] = $row['rank'] !== null ? (int) $row['rank'] : '-';
            $line[] = ($row['scored_count'] ?? 0) > 0
                ? ((int) ($row['tuntas_count'] ?? 0)).'/'.((int) ($row['scored_count'] ?? 0))
                : '-';
        }

        $line[] = (string) ($row['t2q_summary'] ?? '-');
        $line[] = (string) ($row['ekskul_summary'] ?? '-');
        $line[] = (int) ($presensi['sakit'] ?? 0);
        $line[] = (int) ($presensi['izin'] ?? 0);
        $line[] = (int) ($presensi['alpa'] ?? 0);

        if ($showKeputusan) {
            $keputusan = $row['keputusan'] ?? null;
            $line[] = $keputusan instanceof KeputusanKenaikanKelas
                ? $keputusan->formatDecisionStatement()
                : 'Belum Ditentukan';
        }

        return $line;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<int, mixed>  $mapels
     * @return list<int|float|string>
     */
    private function buildFooterRow(array $rows, Collection $mapels, bool $isSd, bool $showKeputusan): array
    {
        $mapelAverages = $this->payload['mapelAverages'] ?? [];
        $summaryStats = $this->payload['summaryStats'] ?? [];

        $footer = ['', '', 'Rata-Rata / Total Kelas', ''];

        if ($isSd) {
            foreach ($mapels as $mp) {
                $avg = $mapelAverages[$mp->id] ?? null;
                $footer[] = $avg !== null ? round((float) $avg, 1) : '-';
            }

            $footer[] = '-';
            $footer[] = isset($summaryStats['class_average']) && $summaryStats['class_average'] !== null
                ? round((float) $summaryStats['class_average'], 2)
                : '-';
            $footer[] = '-';
            $footer[] = '-';
        }

        $totalS = 0;
        $totalI = 0;
        $totalA = 0;
        $decided = 0;

        foreach ($rows as $row) {
            $totalS += (int) ($row['presensi']['sakit'] ?? 0);
            $totalI += (int) ($row['presensi']['izin'] ?? 0);
            $totalA += (int) ($row['presensi']['alpa'] ?? 0);
            if (($row['keputusan'] ?? null) instanceof KeputusanKenaikanKelas) {
                $decided++;
            }
        }

        $footer[] = '-';
        $footer[] = '-';
        $footer[] = $totalS;
        $footer[] = $totalI;
        $footer[] = $totalA;

        if ($showKeputusan) {
            $footer[] = "{$decided}/".count($rows).' Ditetapkan';
        }

        return $footer;
    }
}
