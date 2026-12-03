<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Statistik Presensi Tahunan - {{ $period['label'] ?? 'Tahun Ajaran' }}</title>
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
        $scopeLabel = $selectedKelas
            ? $selectedKelas->jenjang_kelas.' - '.$selectedKelas->nama_kelas
            : (! empty($filters['jenjang']) ? 'Jenjang '.$filters['jenjang'] : 'Seluruh Kelas');
        $hariFilterLabel = ! empty($filters['include_weekend']) ? 'Senin - Minggu' : 'Senin - Jumat';
        $bulanTerbaik = $highlights['bulan_terbaik'] ?? null;
        $bulanTelat = $highlights['bulan_telat_tertinggi'] ?? null;
    @endphp

    @include('pdf.rapor._kop')

    <div class="pr-title">Statistik Presensi Tahunan Peserta Didik</div>
    <div class="pr-subtitle">
        {{ $period['label'] ?? 'Statistik Tahun Ajaran' }} &bull;
        Hari Sekolah: {{ (int) ($period['weekdays_count'] ?? 0) }} hari ({{ $hariFilterLabel }})
    </div>

    <table class="pr-meta">
        <tr>
            <td style="width: 14%;" class="font-bold muted">Sekolah / Unit</td>
            <td style="width: 2%;">:</td>
            <td style="width: 34%;" class="font-bold">{{ $namaSekolah }}</td>
            <td style="width: 15%;" class="font-bold muted">Cakupan</td>
            <td style="width: 2%;">:</td>
            <td style="width: 33%;" class="font-bold">{{ $scopeLabel }}</td>
        </tr>
        <tr>
            <td class="font-bold muted">Ringkasan Data</td>
            <td>:</td>
            <td>{{ (int) ($summary['siswa'] ?? 0) }} Siswa &bull; {{ (int) ($summary['total_catatan'] ?? 0) }} Catatan Presensi</td>
            <td class="font-bold muted">Highlight Bulanan</td>
            <td>:</td>
            <td>
                @if ($bulanTerbaik)
                    Terbaik: <strong>{{ $bulanTerbaik['label'] }} ({{ $bulanTerbaik['persentase_hadir'] }}%)</strong>
                @else
                    -
                @endif
                @if ($bulanTelat)
                    &bull; Puncak Telat: <strong>{{ $bulanTelat['label'] }} ({{ $bulanTelat['terlambat'] }}x)</strong>
                @endif
            </td>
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
                <div class="pr-kpi-label">Izin / Sakit / Alpa</div>
                <div class="pr-kpi-val">{{ (int) ($summary['izin'] ?? 0) }} / {{ (int) ($summary['sakit'] ?? 0) }} / {{ (int) ($summary['alpa'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">% Kehadiran</div>
                <div class="pr-kpi-val">{{ $summary['persentase_hadir'] ?? 0 }}%</div>
            </td>
            <td>
                <div class="pr-kpi-label">Rata Kehadiran Bulanan</div>
                <div class="pr-kpi-val">{{ $highlights['rata_kehadiran_bulanan'] ?? 0 }}%</div>
            </td>
            <td>
                <div class="pr-kpi-label">Predikat Tahunan</div>
                <div class="pr-kpi-val">{{ $summary['predikat']['label'] ?? '-' }}</div>
            </td>
        </tr>
    </table>

    <!-- TABEL 1: RINGKASAN BULANAN -->
    <div class="pr-section-title">A. Ringkasan Kehadiran Bulanan</div>
    <table class="pr-table">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th>Bulan</th>
                <th style="width: 52px;">Hari Efektif</th>
                <th style="width: 32px;">H</th>
                <th style="width: 32px;">T</th>
                <th style="width: 32px;">I</th>
                <th style="width: 32px;">S</th>
                <th style="width: 32px;">A</th>
                <th style="width: 42px;">Total</th>
                <th style="width: 55px;">Telat</th>
                <th style="width: 52px;">% Hadir</th>
                <th style="width: 52px;">% Telat</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($monthlyRows as $index => $mRow)
                @php
                    $mc = $mRow['counts'];
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="font-bold">{{ $mRow['label'] ?? $mRow['bulan'] }}</td>
                    <td class="text-center">{{ (int) ($mRow['weekdays_count'] ?? 0) }}</td>
                    <td class="text-center pr-text-ok">{{ $mc['hadir'] }}</td>
                    <td class="text-center pr-text-warn">{{ $mc['terlambat'] }}</td>
                    <td class="text-center pr-text-info">{{ $mc['izin'] }}</td>
                    <td class="text-center">{{ $mc['sakit'] }}</td>
                    <td class="text-center pr-text-danger">{{ $mc['alpa'] }}</td>
                    <td class="text-center font-bold">{{ $mc['total_catatan'] }}</td>
                    <td class="text-center text-nowrap">{{ $mc['total_telat_menit'] > 0 ? $mc['total_telat_menit'].' mnt' : '-' }}</td>
                    <td class="text-center font-bold">{{ $mc['persentase_hadir'] }}%</td>
                    <td class="text-center">{{ $mc['persentase_terlambat'] ?? 0 }}%</td>
                </tr>
            @empty
                <tr>
                    <td colspan="12" class="text-center muted" style="padding: 10px;">Belum ada data bulanan.</td>
                </tr>
            @endforelse
            @if (count($monthlyRows) > 0)
                <tr class="pr-summary-row">
                    <td colspan="2" class="text-right">Total Periode</td>
                    <td class="text-center">{{ (int) ($period['weekdays_count'] ?? 0) }}</td>
                    <td class="text-center">{{ $summary['hadir'] ?? 0 }}</td>
                    <td class="text-center">{{ $summary['terlambat'] ?? 0 }}</td>
                    <td class="text-center">{{ $summary['izin'] ?? 0 }}</td>
                    <td class="text-center">{{ $summary['sakit'] ?? 0 }}</td>
                    <td class="text-center">{{ $summary['alpa'] ?? 0 }}</td>
                    <td class="text-center">{{ $summary['total_catatan'] ?? 0 }}</td>
                    <td class="text-center">{{ ($summary['total_telat_menit'] ?? 0) > 0 ? $summary['total_telat_menit'].' mnt' : '-' }}</td>
                    <td class="text-center">{{ $summary['persentase_hadir'] ?? 0 }}%</td>
                    <td class="text-center">{{ $summary['persentase_terlambat'] ?? 0 }}%</td>
                </tr>
            @endif
        </tbody>
    </table>

    <!-- TABEL 2: RINCIAN SISWA (class_detail) ATAU PER KELAS (all_classes) -->
    @if ($selectedKelas !== null)
        <div class="pr-section-title">B. Rincian Kehadiran Siswa ({{ $selectedKelas->nama_kelas }})</div>
        <table class="pr-table">
            <thead>
                <tr>
                    <th style="width: 24px;">No</th>
                    <th style="width: 64px;">NIS</th>
                    <th>Nama Peserta Didik</th>
                    <th style="width: 24px;">L/P</th>
                    <th style="width: 28px;">H</th>
                    <th style="width: 28px;">T</th>
                    <th style="width: 28px;">I</th>
                    <th style="width: 28px;">S</th>
                    <th style="width: 28px;">A</th>
                    <th style="width: 38px;">Total</th>
                    <th style="width: 48px;">Telat</th>
                    <th style="width: 48px;">% Hadir</th>
                    <th style="width: 48px;">% Telat</th>
                    <th style="width: 74px;">Predikat</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($studentRows as $index => $sRow)
                    @php
                        $anggota = $sRow['anggota'];
                        $siswa = $anggota->siswa;
                        $sc = $sRow['counts'];
                    @endphp
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="text-center text-nowrap">{{ $anggota->siswa_nis ?? '-' }}</td>
                        <td class="font-bold">{{ $siswa?->nama_lengkap ?? '-' }}</td>
                        <td class="text-center">{{ $siswa?->jenis_kelamin ?: '-' }}</td>
                        <td class="text-center pr-text-ok">{{ $sc['hadir'] }}</td>
                        <td class="text-center pr-text-warn">{{ $sc['terlambat'] }}</td>
                        <td class="text-center pr-text-info">{{ $sc['izin'] }}</td>
                        <td class="text-center">{{ $sc['sakit'] }}</td>
                        <td class="text-center pr-text-danger">{{ $sc['alpa'] }}</td>
                        <td class="text-center font-bold">{{ $sc['total_catatan'] }}</td>
                        <td class="text-center text-nowrap">{{ $sc['total_telat_menit'] > 0 ? $sc['total_telat_menit'].' mnt' : '-' }}</td>
                        <td class="text-center font-bold">{{ $sc['persentase_hadir'] }}%</td>
                        <td class="text-center">{{ $sc['persentase_terlambat'] ?? 0 }}%</td>
                        <td class="text-center font-bold">{{ $sc['predikat']['label'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="14" class="text-center muted" style="padding: 12px;">Belum ada siswa terdaftar di kelas ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @else
        @if (count($classRows) > 0)
            <div class="pr-section-title">B. Rincian Kehadiran Per Kelas</div>
            <table class="pr-table">
                <thead>
                    <tr>
                        <th style="width: 24px;">No</th>
                        <th>Kelas</th>
                        <th style="width: 42px;">Jenjang</th>
                        <th style="width: 85px;">Tahun Ajaran</th>
                        <th>Wali Kelas</th>
                        <th style="width: 36px;">Siswa</th>
                        <th style="width: 28px;">H</th>
                        <th style="width: 28px;">T</th>
                        <th style="width: 28px;">I</th>
                        <th style="width: 28px;">S</th>
                        <th style="width: 28px;">A</th>
                        <th style="width: 36px;">Total</th>
                        <th style="width: 48px;">% Hadir</th>
                        <th style="width: 72px;">Predikat</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($classRows as $index => $cRow)
                        @php
                            $k = $cRow['kelas'];
                            $cc = $cRow['counts'];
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
                            <td class="text-center font-bold">{{ $cRow['siswa_count'] }}</td>
                            <td class="text-center pr-text-ok">{{ $cc['hadir'] }}</td>
                            <td class="text-center pr-text-warn">{{ $cc['terlambat'] }}</td>
                            <td class="text-center pr-text-info">{{ $cc['izin'] }}</td>
                            <td class="text-center">{{ $cc['sakit'] }}</td>
                            <td class="text-center pr-text-danger">{{ $cc['alpa'] }}</td>
                            <td class="text-center font-bold">{{ $cc['total_catatan'] }}</td>
                            <td class="text-center font-bold">{{ $cc['persentase_hadir'] }}%</td>
                            <td class="text-center font-bold">{{ $cc['predikat']['label'] ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @include('pdf.presensi._signature')
</body>

</html>
