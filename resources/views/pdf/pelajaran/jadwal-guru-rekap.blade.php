<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Rekap Beban Mengajar Guru - PION</title>
    @include('pdf.presensi._styles')
    <style>
        .jp-sub-note {
            display: block;
            font-size: 7.5px;
            color: #64748b;
            font-weight: 400;
            margin-top: 2px;
        }
    </style>
</head>

<body>
    <div class="pdf-page-footer">
        <span class="pdf-page-number"></span>
    </div>

    @php
        $teacherWorkload = $teacherWorkload ?? ['rows' => collect(), 'totals' => ['guru' => 0, 'mengajar' => 0, 'jp' => 0, 'kelas' => 0, 'hari' => 0]];
        $rows = $teacherWorkload['rows'] ?? collect();
        $totals = $teacherWorkload['totals'] ?? ['guru' => 0, 'mengajar' => 0, 'jp' => 0, 'kelas' => 0, 'hari' => 0];
        $selectedTa = $selectedTahunAjaran ?? null;
        $selectedKelas = $selectedKelas ?? null;
        $filters = $filters ?? [];
        $titimangsa = $titimangsa ?? null;
        $hariOptions = $hariOptions ?? \App\Models\Admin\Pelajaran\JadwalPelajaran::HARI_OPTIONS;

        $taLabel = $selectedTa
            ? $selectedTa->nama_tahun_ajaran.' ('.strtoupper((string) $selectedTa->semester).($selectedTa->is_active ? ' • Aktif' : '').')'
            : 'Semua Tahun Ajaran';
        $periodeSemester = '-';
        if ($selectedTa && method_exists($selectedTa, 'academicMonthKeys')) {
            $monthKeys = $selectedTa->academicMonthKeys();
            if ($monthKeys !== []) {
                $startDate = \Carbon\Carbon::createFromFormat('Y-m', $monthKeys[0])?->startOfMonth()->locale('id')->translatedFormat('d F Y');
                $endDate = \Carbon\Carbon::createFromFormat('Y-m', $monthKeys[count($monthKeys) - 1])?->endOfMonth()->locale('id')->translatedFormat('d F Y');
                if ($startDate && $endDate) {
                    $periodeSemester = "{$startDate} - {$endDate}";
                }
            }
        }
        $unitLabel = ! empty($filters['unit']) ? strtoupper((string) $filters['unit']) : 'Semua Unit';
        $kelasLabel = $selectedKelas
            ? strtoupper((string) $selectedKelas->jenjang_kelas).' - '.$selectedKelas->nama_kelas
            : 'Semua Kelas';
        $hariFilterLabel = ! empty($filters['hari'])
            ? ($hariOptions[(int) $filters['hari']] ?? 'Semua Hari')
            : 'Senin - Jumat';
    @endphp

    @include('pdf.rapor._kop')

    <div class="pr-title">Rekap Beban Mengajar Guru (Jadwal Pelajaran)</div>
    <div class="pr-subtitle">
        Tahun Ajaran: <strong>{{ $taLabel }}</strong>
        @if ($periodeSemester !== '-')
            &bull; Periode: <strong>{{ $periodeSemester }}</strong>
        @endif
    </div>

    <table class="pr-meta">
        <tr>
            <td style="width: 15%;" class="font-bold muted">Tahun Ajaran</td>
            <td style="width: 2%;">:</td>
            <td style="width: 33%;" class="font-bold">{{ $taLabel }}</td>
            <td style="width: 15%;" class="font-bold muted">Unit / Kelas</td>
            <td style="width: 2%;">:</td>
            <td style="width: 33%;" class="font-bold">{{ $unitLabel }} &bull; {{ $kelasLabel }}</td>
        </tr>
        <tr>
            <td class="font-bold muted">Periode Semester</td>
            <td>:</td>
            <td>{{ $periodeSemester }}</td>
            <td class="font-bold muted">Cakupan Hari</td>
            <td>:</td>
            <td>{{ $hariFilterLabel }} (Slot Aktif Berguru)</td>
        </tr>
    </table>

    <table class="pr-kpi">
        <tr>
            <td>
                <div class="pr-kpi-label">Total Guru Mengajar</div>
                <div class="pr-kpi-val">{{ (int) ($totals['guru'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Total Sesi Mengajar</div>
                <div class="pr-kpi-val pr-text-ok">{{ (int) ($totals['mengajar'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Total JP / Minggu</div>
                <div class="pr-kpi-val" style="color: #c2410c;">{{ (int) ($totals['jp'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Cakupan Kelas</div>
                <div class="pr-kpi-val pr-text-info">{{ (int) ($totals['kelas'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Hari Mengajar</div>
                <div class="pr-kpi-val">{{ (int) ($totals['hari'] ?? 0) }}</div>
            </td>
        </tr>
    </table>

    <table class="pr-table">
        <thead>
            <tr>
                <th rowspan="2" style="width: 4%;">No</th>
                <th rowspan="2" class="text-left" style="width: 34%;">Guru</th>
                <th colspan="4">Jumlah (Beban Mengajar Mingguan)</th>
            </tr>
            <tr>
                <th style="width: 12%;">Mengajar</th>
                <th style="width: 12%;">JP</th>
                <th style="width: 19%;">Kelas</th>
                <th style="width: 19%;">Hari</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $idx => $row)
                @php
                    $shortDays = array_map(
                        static fn (string $d): string => \Illuminate\Support\Str::limit($d, 3, ''),
                        $row['hari_names'] ?? []
                    );
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        <span class="font-bold">{{ $row['nama_guru'] }}</span>
                        <span class="jp-sub-note">NIPY: {{ $row['nipy'] }}</span>
                    </td>
                    <td class="text-center font-bold">{{ (int) $row['mengajar_count'] }}</td>
                    <td class="text-center font-bold" style="color: #c2410c;">{{ (int) $row['jp_count'] }}</td>
                    <td class="text-center">
                        <span class="font-bold">{{ (int) $row['kelas_count'] }}</span>
                        @if (! empty($row['kelas_names']))
                            <span class="jp-sub-note">{{ implode(', ', $row['kelas_names']) }}</span>
                        @endif
                    </td>
                    <td class="text-center">
                        <span class="font-bold">{{ (int) $row['hari_count'] }}</span>
                        @if (! empty($shortDays))
                            <span class="jp-sub-note">{{ implode(', ', $shortDays) }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center muted" style="padding: 16px;">
                        Belum ada jadwal pelajaran aktif dengan guru pengampu pada filter terpilih.
                    </td>
                </tr>
            @endforelse

            @if (count($rows) > 0)
                <tr class="pr-summary-row">
                    <td colspan="2" class="text-right">Total Keseluruhan ({{ (int) ($totals['guru'] ?? 0) }} Guru)</td>
                    <td class="text-center">{{ (int) ($totals['mengajar'] ?? 0) }}</td>
                    <td class="text-center">{{ (int) ($totals['jp'] ?? 0) }}</td>
                    <td class="text-center">{{ (int) ($totals['kelas'] ?? 0) }}</td>
                    <td class="text-center">{{ (int) ($totals['hari'] ?? 0) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="muted" style="font-size: 8px; margin-top: 4px;">
        Catatan: Kolom <strong>Mengajar</strong> menghitung blok sesi pertemuan (jam berurutan mapel &amp; kelas yang sama dihitung 1 sesi),
        sedangkan <strong>JP</strong> menghitung total slot jam pelajaran per minggu tanpa sesi asistensi/tambahan.
        Dicetak oleh {{ $printedBy ?? 'Admin' }} pada {{ $printedAt ?? '-' }}.
    </div>

    @include('pdf.presensi._signature')
</body>

</html>
