<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Rekap Presensi Siswa - {{ $period['label'] ?? 'Bulanan' }}</title>
    @include('pdf.presensi._styles')
</head>

<body>
    <div class="pdf-page-footer">
        <span class="pdf-page-number"></span>
    </div>

    @php
        $namaSekolah = $sekolah?->nama_sekolah ?: ($selectedKelas?->jenjang_kelas
            ? strtoupper((string) $selectedKelas->jenjang_kelas).' Prima Insani'
            : 'Yayasan Prima Insani');
        $waliNama = $selectedKelas && $selectedKelas->relationLoaded('waliKelas') && $selectedKelas->waliKelas
            ? $selectedKelas->waliKelas->nama_gelar
            : ($selectedKelas?->karyawan_nipy ?: '-');
        $scopeLabel = $mode === 'class_detail' && $selectedKelas
            ? $selectedKelas->jenjang_kelas.' - '.$selectedKelas->nama_kelas
            : 'Seluruh Kelas';
        $hariFilterLabel = ! empty($filters['include_weekend']) ? 'Senin - Minggu' : 'Senin - Jumat';
    @endphp

    @include('pdf.rapor._kop')

    <div class="pr-title">Rekap &amp; Persentase Presensi Siswa</div>
    <div class="pr-subtitle">
        Periode: <strong>{{ $period['label'] ?? '-' }}</strong> &bull;
        Hari Efektif: {{ (int) ($period['weekdays_count'] ?? 0) }} hari ({{ $hariFilterLabel }})
    </div>

    <table class="pr-meta">
        <tr>
            <td style="width: 14%;" class="font-bold muted">Sekolah / Unit</td>
            <td style="width: 2%;">:</td>
            <td style="width: 34%;" class="font-bold">{{ $namaSekolah }}</td>
            <td style="width: 15%;" class="font-bold muted">Cakupan Kelas</td>
            <td style="width: 2%;">:</td>
            <td style="width: 33%;" class="font-bold">{{ $scopeLabel }}</td>
        </tr>
        <tr>
            <td class="font-bold muted">{{ $mode === 'class_detail' ? 'Wali Kelas' : 'Jumlah Kelas' }}</td>
            <td>:</td>
            <td>{{ $mode === 'class_detail' ? $waliNama : ((int) ($summary['jumlah_kelas'] ?? count($classRows)).' Kelas') }}</td>
            <td class="font-bold muted">Total Siswa</td>
            <td>:</td>
            <td>{{ (int) ($summary['siswa'] ?? 0) }} Siswa &bull; {{ (int) ($summary['total_catatan'] ?? 0) }} Catatan Presensi</td>
        </tr>
    </table>

    <table class="pr-kpi">
        <tr>
            <td>
                <div class="pr-kpi-label">Hadir (H)</div>
                <div class="pr-kpi-val pr-text-ok">{{ (int) ($summary['hadir'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Terlambat (T)</div>
                <div class="pr-kpi-val pr-text-warn">{{ (int) ($summary['terlambat'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Izin (I)</div>
                <div class="pr-kpi-val pr-text-info">{{ (int) ($summary['izin'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Sakit (S)</div>
                <div class="pr-kpi-val">{{ (int) ($summary['sakit'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Alpa (A)</div>
                <div class="pr-kpi-val pr-text-danger">{{ (int) ($summary['alpa'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">% Kehadiran</div>
                <div class="pr-kpi-val">{{ $summary['persentase_hadir'] ?? 0 }}%</div>
            </td>
            <td>
                <div class="pr-kpi-label">Akumulasi Telat</div>
                <div class="pr-kpi-val">{{ (int) ($summary['total_telat_menit'] ?? 0) }} mnt</div>
            </td>
        </tr>
    </table>

    <table class="pr-table">
        @if ($mode === 'class_detail')
            <thead>
                <tr>
                    <th style="width: 26px;">No</th>
                    <th style="width: 68px;">NIS</th>
                    <th>Nama Peserta Didik</th>
                    <th style="width: 26px;">L/P</th>
                    <th style="width: 30px;">H</th>
                    <th style="width: 30px;">T</th>
                    <th style="width: 30px;">I</th>
                    <th style="width: 30px;">S</th>
                    <th style="width: 30px;">A</th>
                    <th style="width: 38px;">Total</th>
                    <th style="width: 52px;">Telat</th>
                    <th style="width: 52px;">% Hadir</th>
                    <th style="width: 52px;">% Telat</th>
                    <th style="width: 78px;">Predikat</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($studentRows as $index => $row)
                    @php
                        $anggota = $row['anggota'];
                        $siswa = $anggota->siswa;
                        $counts = $row['counts'];
                    @endphp
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="text-center text-nowrap">{{ $anggota->siswa_nis ?? '-' }}</td>
                        <td class="font-bold">{{ $siswa?->nama_lengkap ?? '-' }}</td>
                        <td class="text-center">{{ $siswa?->jenis_kelamin ?: '-' }}</td>
                        <td class="text-center pr-text-ok">{{ $counts['hadir'] }}</td>
                        <td class="text-center pr-text-warn">{{ $counts['terlambat'] }}</td>
                        <td class="text-center pr-text-info">{{ $counts['izin'] }}</td>
                        <td class="text-center">{{ $counts['sakit'] }}</td>
                        <td class="text-center pr-text-danger">{{ $counts['alpa'] }}</td>
                        <td class="text-center font-bold">{{ $counts['total_catatan'] }}</td>
                        <td class="text-center text-nowrap">{{ $counts['total_telat_menit'] > 0 ? $counts['total_telat_menit'].' mnt' : '-' }}</td>
                        <td class="text-center font-bold">{{ $counts['persentase_hadir'] }}%</td>
                        <td class="text-center">{{ $counts['persentase_terlambat'] ?? 0 }}%</td>
                        <td class="text-center font-bold">{{ $counts['predikat']['label'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="14" class="text-center muted" style="padding: 16px;">
                            Belum ada anggota siswa pada kelas ini.
                        </td>
                    </tr>
                @endforelse

                @if (count($studentRows) > 0)
                    <tr class="pr-summary-row">
                        <td colspan="4" class="text-right">Total Kelas ({{ count($studentRows) }} Siswa)</td>
                        <td class="text-center">{{ $summary['hadir'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['terlambat'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['izin'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['sakit'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['alpa'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['total_catatan'] ?? 0 }}</td>
                        <td class="text-center">{{ ($summary['total_telat_menit'] ?? 0) > 0 ? $summary['total_telat_menit'].' mnt' : '-' }}</td>
                        <td class="text-center">{{ $summary['persentase_hadir'] ?? 0 }}%</td>
                        <td class="text-center">{{ $summary['persentase_terlambat'] ?? 0 }}%</td>
                        <td class="text-center">{{ $summary['predikat']['label'] ?? '-' }}</td>
                    </tr>
                @endif
            </tbody>
        @else
            <thead>
                <tr>
                    <th style="width: 26px;">No</th>
                    <th>Kelas</th>
                    <th style="width: 44px;">Jenjang</th>
                    <th style="width: 90px;">Tahun Ajaran</th>
                    <th>Wali Kelas</th>
                    <th style="width: 38px;">Siswa</th>
                    <th style="width: 28px;">H</th>
                    <th style="width: 28px;">T</th>
                    <th style="width: 28px;">I</th>
                    <th style="width: 28px;">S</th>
                    <th style="width: 28px;">A</th>
                    <th style="width: 36px;">Total</th>
                    <th style="width: 48px;">Telat</th>
                    <th style="width: 48px;">% Hadir</th>
                    <th style="width: 48px;">% Telat</th>
                    <th style="width: 72px;">Predikat</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($classRows as $index => $row)
                    @php
                        $k = $row['kelas'];
                        $counts = $row['counts'];
                        $kTa = $k->relationLoaded('tahunAjaran') && $k->tahunAjaran
                            ? $k->tahunAjaran->nama_tahun_ajaran.' ('.strtoupper((string) $k->tahunAjaran->semester).')'
                            : '-';
                        $kWali = $k->relationLoaded('waliKelas') && $k->waliKelas
                            ? $k->waliKelas->nama_gelar
                            : ($k->karyawan_nipy ?: '-');
                    @endphp
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="font-bold">{{ $k->nama_kelas }}</td>
                        <td class="text-center">{{ strtoupper((string) $k->jenjang_kelas) }}</td>
                        <td class="text-center text-nowrap">{{ $kTa }}</td>
                        <td>{{ $kWali }}</td>
                        <td class="text-center font-bold">{{ $row['siswa_count'] }}</td>
                        <td class="text-center pr-text-ok">{{ $counts['hadir'] }}</td>
                        <td class="text-center pr-text-warn">{{ $counts['terlambat'] }}</td>
                        <td class="text-center pr-text-info">{{ $counts['izin'] }}</td>
                        <td class="text-center">{{ $counts['sakit'] }}</td>
                        <td class="text-center pr-text-danger">{{ $counts['alpa'] }}</td>
                        <td class="text-center font-bold">{{ $counts['total_catatan'] }}</td>
                        <td class="text-center text-nowrap">{{ $counts['total_telat_menit'] > 0 ? $counts['total_telat_menit'].' mnt' : '-' }}</td>
                        <td class="text-center font-bold">{{ $counts['persentase_hadir'] }}%</td>
                        <td class="text-center">{{ $counts['persentase_terlambat'] ?? 0 }}%</td>
                        <td class="text-center font-bold">{{ $counts['predikat']['label'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="16" class="text-center muted" style="padding: 16px;">
                            Belum ada data kelas yang sesuai filter.
                        </td>
                    </tr>
                @endforelse

                @if (count($classRows) > 0)
                    <tr class="pr-summary-row">
                        <td colspan="5" class="text-right">Total Keseluruhan ({{ count($classRows) }} Kelas)</td>
                        <td class="text-center">{{ $summary['siswa'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['hadir'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['terlambat'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['izin'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['sakit'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['alpa'] ?? 0 }}</td>
                        <td class="text-center">{{ $summary['total_catatan'] ?? 0 }}</td>
                        <td class="text-center">{{ ($summary['total_telat_menit'] ?? 0) > 0 ? $summary['total_telat_menit'].' mnt' : '-' }}</td>
                        <td class="text-center">{{ $summary['persentase_hadir'] ?? 0 }}%</td>
                        <td class="text-center">{{ $summary['persentase_terlambat'] ?? 0 }}%</td>
                        <td class="text-center">{{ $summary['predikat']['label'] ?? '-' }}</td>
                    </tr>
                @endif
            </tbody>
        @endif
    </table>

    @include('pdf.presensi._signature')
</body>

</html>

