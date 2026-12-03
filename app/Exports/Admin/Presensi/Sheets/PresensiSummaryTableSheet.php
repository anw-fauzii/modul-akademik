<?php

namespace App\Exports\Admin\Presensi\Sheets;

use App\Exports\Admin\Presensi\Concerns\FormatsPresensiExportSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet generik reusable (DRY) untuk worksheet ringkasan bulanan, siswa, kelas, maupun semester/jenjang.
 */
class PresensiSummaryTableSheet implements FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
{
    use FormatsPresensiExportSheet;

    /**
     * @param  list<list<int|float|string|null>>  $metaRows
     * @param  list<string>  $headers
     * @param  list<list<int|float|string|null>>  $dataRows
     * @param  list<int|float|string|null>|null  $footerRow
     */
    public function __construct(
        private readonly string $sheetTitle,
        private readonly string $headingTitle,
        private readonly array $metaRows,
        private readonly array $headers,
        private readonly array $dataRows,
        private readonly ?array $footerRow = null,
        private readonly string $emptyMessage = 'Belum ada data pada filter terpilih.',
        private readonly string $freezePane = 'B6'
    ) {}

    /**
     * @return list<list<int|float|string|null>>
     */
    public function array(): array
    {
        $rows = [
            [$this->headingTitle],
            ...$this->metaRows,
            [],
            $this->headers,
        ];

        if ($this->dataRows !== []) {
            foreach ($this->dataRows as $dataRow) {
                $rows[] = $dataRow;
            }
            if ($this->footerRow !== null) {
                $rows[] = $this->footerRow;
            }
        } else {
            $rows[] = [$this->emptyMessage];
        }

        return $rows;
    }

    public function title(): string
    {
        return $this->sanitizeSheetTitle($this->sheetTitle, 'Sheet');
    }

    /**
     * @return array<int|string, array<string, mixed>>|null
     */
    public function styles(Worksheet $sheet): ?array
    {
        $headerRow = 2 + count($this->metaRows) + 1;
        $hasRows = $this->dataRows !== [];
        $hasFooter = $hasRows && $this->footerRow !== null;
        $lastRow = $headerRow + ($hasRows ? count($this->dataRows) + ($hasFooter ? 1 : 0) : 1);

        return $this->applyPresensiTableStyles(
            $sheet,
            $headerRow,
            count($this->headers),
            $lastRow,
            $hasRows,
            $hasFooter,
            $this->freezePane
        );
    }
}

