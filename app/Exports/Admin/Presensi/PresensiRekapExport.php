<?php

namespace App\Exports\Admin\Presensi;

use App\Exports\Admin\Presensi\Concerns\FormatsPresensiExportSheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PresensiRekapExport implements Export, FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
{
    use FormatsPresensiExportSheet;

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
        $mode = (string) ($this->payload['mode'] ?? 'all_classes');
        $selectedKelas = $this->payload['selectedKelas'] ?? null;
        $sekolah = $this->payload['sekolah'] ?? null;
        $period = $this->payload['period'] ?? [];
        $summary = $this->payload['summary'] ?? [];
        $filters = $this->payload['filters'] ?? [];
        $studentRows = $this->payload['studentRows'] ?? [];
        $classRows = $this->payload['classRows'] ?? [];

        $namaSekolah = $sekolah?->nama_sekolah ?: ($selectedKelas?->jenjang_kelas
            ? strtoupper((string) $selectedKelas->jenjang_kelas).' Prima Insani'
            : 'Yayasan Prima Insani');
        $periodLabel = (string) ($period['label'] ?? '-');
        $hariEfektif = (int) ($period['weekdays_count'] ?? 0).' hari';
        $hariCakupan = ! empty($filters['include_weekend']) ? 'Senin-Minggu' : 'Senin-Jumat';

        $scopeLabel = $mode === 'class_detail' && $selectedKelas
            ? $selectedKelas->jenjang_kelas.' - '.$selectedKelas->nama_kelas
            : 'Seluruh Kelas';

        $headers = $mode === 'class_detail'
            ? ['No', 'NIS', 'Nama Siswa', 'L/P', 'Hadir (H)', 'Telat (T)', 'Izin (I)', 'Sakit (S)', 'Alpa (A)', 'Total Catatan', 'Telat (Menit)', '% Kehadiran', '% Keterlambatan', 'Predikat']
            : ['No', 'Kelas', 'Jenjang', 'Tahun Ajaran', 'Wali Kelas', 'Jml Siswa', 'Hadir (H)', 'Telat (T)', 'Izin (I)', 'Sakit (S)', 'Alpa (A)', 'Total Catatan', 'Telat (Menit)', '% Kehadiran', '% Keterlambatan', 'Predikat'];

        $this->columnCount = count($headers);

        $rows = [
            ['REKAP & PERSENTASE PRESENSI SISWA'],
            ['Unit / Sekolah', ": {$namaSekolah}", '', 'Periode', ": {$periodLabel}"],
            ['Cakupan Kelas', ": {$scopeLabel}", '', 'Hari Efektif', ": {$hariEfektif} ({$hariCakupan})"],
            [],
            $headers,
        ];

        $dataSource = $mode === 'class_detail' ? $studentRows : $classRows;
        $this->hasRows = count($dataSource) > 0;

        if ($this->hasRows) {
            foreach ($dataSource as $index => $row) {
                $rows[] = $mode === 'class_detail'
                    ? $this->buildStudentRekapRow($index + 1, $row)
                    : $this->buildClassRekapRow($index + 1, $row);
            }

            if ($mode === 'class_detail') {
                $rows[] = [
                    'Total Kelas ('.count($studentRows).' Siswa)',
                    '',
                    '',
                    '',
                    ...$this->buildAttendanceMetricCells($summary),
                ];
            } else {
                $rows[] = [
                    'Total Keseluruhan ('.count($classRows).' Kelas)',
                    '',
                    '',
                    '',
                    '',
                    (int) ($summary['siswa'] ?? 0),
                    ...$this->buildAttendanceMetricCells($summary),
                ];
            }
        } else {
            $rows[] = ['Belum ada data presensi pada periode dan filter ini.'];
        }

        $this->lastRow = count($rows);

        return $rows;
    }

    public function title(): string
    {
        $selectedKelas = $this->payload['selectedKelas'] ?? null;
        $label = $selectedKelas ? 'Rekap '.$selectedKelas->nama_kelas : 'Rekap Semua Kelas';

        return $this->sanitizeSheetTitle($label, 'Rekap Presensi');
    }

    /**
     * @return array<int|string, array<string, mixed>>|null
     */
    public function styles(Worksheet $sheet): ?array
    {
        $freeze = ($this->payload['mode'] ?? '') === 'class_detail' ? 'D6' : 'C6';

        return $this->applyPresensiTableStyles(
            $sheet,
            self::HEADER_ROW,
            $this->columnCount,
            $this->lastRow,
            $this->hasRows,
            true,
            $freeze
        );
    }
}

