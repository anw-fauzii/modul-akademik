<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Rekap Semester Jurnal Mengajar KBM (SD) - {{ $periodLabel ?? 'Semester' }}</title>
    @include('pdf.presensi._styles')
</head>

<body>
    <div class="pdf-page-footer">
        <span class="pdf-page-number"></span>
    </div>

    @php
        $namaSekolah = $sekolah?->nama_sekolah ?: 'SD Prima Insani';
        $taLabel = $selectedTahunAjaran?->full_label ?? '-';
        $scopeLabel = $selectedKelas
            ? 'Kelas '.$selectedKelas->nama_kelas.' (Tingkat '.$selectedKelas->tingkatan_kelas.')'
            : 'Seluruh Kelas SD ('.($peranDiKelas ?: 'Admin').')';
        $rekap = $rekapSemester ?? [];
        $teacherRows = $rekap['teacherRows'] ?? collect();
        $mapelTpRows = $rekap['mapelTpRows'] ?? collect();
        $studentEventRows = $rekap['studentEventRows'] ?? collect();
        $totals = $rekap['totals'] ?? [];
        $summaryStats = $summary ?? [];
    @endphp

    @include('pdf.rapor._kop')

    <div class="pr-title">Rekap Semester Jurnal Mengajar KBM (Jenjang SD)</div>
    <div class="pr-subtitle">
        Tahun Ajaran: <strong>{{ $taLabel }}</strong> &bull;
        Periode: <strong>{{ $periodLabel ?? '1 Semester Penuh' }}</strong>
    </div>

    <table class="pr-meta">
        <tr>
            <td style="width: 14%;" class="font-bold muted">Sekolah / Unit</td>
            <td style="width: 2%;">:</td>
            <td style="width: 34%;" class="font-bold">{{ $namaSekolah }}</td>
            <td style="width: 15%;" class="font-bold muted">Cakupan Data</td>
            <td style="width: 2%;">:</td>
            <td style="width: 33%;" class="font-bold">{{ $scopeLabel }}</td>
        </tr>
        <tr>
            <td class="font-bold muted">Total Realisasi</td>
            <td>:</td>
            <td>{{ (int) ($totals['sesi'] ?? 0) }} Sesi KBM ({{ (int) ($totals['jp'] ?? 0) }} JP)</td>
            <td class="font-bold muted">Dicetak Pada</td>
            <td>:</td>
            <td>{{ $printedAt ?? '-' }} oleh {{ $printedBy ?? '-' }}</td>
        </tr>
    </table>

    <table class="pr-kpi">
        <tr>
            <td>
                <div class="pr-kpi-label">Total Sesi KBM</div>
                <div class="pr-kpi-val">{{ (int) ($totals['sesi'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Total JP Aktual</div>
                <div class="pr-kpi-val">{{ (int) ($totals['jp'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Sesi Inval</div>
                <div class="pr-kpi-val pr-text-warn">{{ (int) ($summaryStats['inval'] ?? 0) }}</div>
            </td>
            <td>
                <div class="pr-kpi-label">Guru Terlambat</div>
                <div class="pr-kpi-val pr-text-danger">
                    {{ (int) ($summaryStats['guru_terlambat'] ?? 0) }}x ({{ (int) ($summaryStats['total_telat_menit'] ?? 0) }}m)
                </div>
            </td>
            <td>
                <div class="pr-kpi-label">Progres TP SD</div>
                <div class="pr-kpi-val pr-text-ok">
                    {{ (int) ($totals['covered_tp'] ?? 0) }}/{{ (int) ($totals['master_tp'] ?? 0) }}
                    @if (($totals['progress_pct'] ?? null) !== null)
                        ({{ $totals['progress_pct'] }}%)
                    @endif
                </div>
            </td>
            <td>
                <div class="pr-kpi-label">Kejadian Siswa</div>
                <div class="pr-kpi-val pr-text-info">{{ (int) ($summaryStats['kejadian_siswa'] ?? 0) }}</div>
            </td>
        </tr>
    </table>

    <!-- 1. REKAP PELAKSANAAN & KETERLAMBATAN GURU -->
    <div style="font-size: 8.4pt; font-weight: bold; color: #0f172a; margin: 6px 0 4px 0;">
        1. Rekap Realisasi Mengajar &amp; Keterlambatan Guru (Tanpa Tugas Mandiri / Dibatalkan pada JP)
    </div>
    <table class="pr-table" style="margin-bottom: 10px;">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th style="width: 170px;">Nama Guru Pengajar</th>
                <th style="width: 48px;">Mengajar</th>
                <th style="width: 34px;">JP</th>
                <th style="width: 90px;">Kelas</th>
                <th style="width: 34px;">Hari</th>
                <th style="width: 38px;">Tugas</th>
                <th style="width: 38px;">Batal</th>
                <th style="width: 48px;">Tepat Wkt</th>
                <th style="width: 44px;">Telat (x)</th>
                <th style="width: 44px;">Telat (m)</th>
                <th>Keterangan Keterlambatan Guru</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($teacherRows as $tRow)
                @php
                    $ketTelatList = $tRow['keterangan_telat_list'] ?? [];
                    $mengajarSesi = (int) ($tRow['mengajar_sesi'] ?? $tRow['total_sesi'] ?? 0);
                    $mengajarJp = (int) ($tRow['mengajar_jp'] ?? $tRow['total_jp'] ?? 0);
                    $kelasCount = (int) ($tRow['kelas_count'] ?? count($tRow['kelas_list'] ?? []));
                    $hariCount = (int) ($tRow['hari_count'] ?? 0);
                    $kelasListStr = implode(', ', $tRow['kelas_list'] ?? []);
                @endphp
                <tr>
                    <td class="text-center">{{ $loop->iteration }}</td>
                    <td>
                        <div class="font-bold">{{ $tRow['nama_guru'] }}</div>
                        <div class="muted" style="font-size: 7px;">{{ $tRow['nipy'] ?? '-' }}</div>
                    </td>
                    <td class="text-center font-bold">
                        {{ $mengajarSesi }}
                        @if ((int) ($tRow['inval'] ?? 0) > 0)
                            <div class="muted" style="font-size: 6.5px; font-weight: normal;">Inval: {{ (int) $tRow['inval'] }}</div>
                        @endif
                    </td>
                    <td class="text-center font-bold">{{ $mengajarJp }}</td>
                    <td class="text-center">
                        <span class="font-bold">{{ $kelasCount }}</span>
                        @if ($kelasListStr !== '')
                            <div class="muted" style="font-size: 6.5px;">{{ $kelasListStr }}</div>
                        @endif
                    </td>
                    <td class="text-center font-bold">{{ $hariCount }}</td>
                    <td class="text-center">{{ (int) ($tRow['tugas_mandiri'] ?? 0) }}</td>
                    <td class="text-center">{{ (int) ($tRow['dibatalkan'] ?? 0) }}</td>
                    <td class="text-center pr-text-ok">{{ (int) ($tRow['tepat_waktu'] ?? 0) }}</td>
                    <td class="text-center {{ (int) ($tRow['terlambat_count'] ?? 0) > 0 ? 'pr-text-danger font-bold' : '' }}">
                        {{ (int) ($tRow['terlambat_count'] ?? 0) }}
                    </td>
                    <td class="text-center">{{ (int) ($tRow['total_telat_menit'] ?? 0) }}</td>
                    <td>{{ $ketTelatList !== [] ? implode(' | ', $ketTelatList) : '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="12" class="text-center muted">Belum ada data pelaksanaan guru pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- 2. REKAP PROGRES MAPEL & TUJUAN PEMBELAJARAN (TP) -->
    <div style="font-size: 8.4pt; font-weight: bold; color: #0f172a; margin: 6px 0 4px 0;">
        2. Rekap Realisasi &amp; Progres Tujuan Pembelajaran (TP vs Master TP)
    </div>
    <table class="pr-table" style="margin-bottom: 10px;">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th style="width: 75px;">Kelas</th>
                <th style="width: 145px;">Mata Pelajaran</th>
                <th style="width: 48px;">Sesi</th>
                <th style="width: 38px;">JP</th>
                <th style="width: 68px;">Progres TP</th>
                <th>TP Sudah Diajarkan</th>
                <th>TP Belum Diajarkan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($mapelTpRows as $mRow)
                <tr>
                    <td class="text-center">{{ $loop->iteration }}</td>
                    <td class="font-bold">{{ $mRow['kelas_nama'] }}</td>
                    <td class="font-bold">{{ $mRow['mapel_nama'] }}</td>
                    <td class="text-center">{{ (int) $mRow['total_pertemuan'] }}</td>
                    <td class="text-center">{{ (int) $mRow['total_jp'] }}</td>
                    <td class="text-center font-bold">
                        @if (! empty($mRow['is_non_mapel']))
                            -
                        @else
                            {{ (int) $mRow['covered_tp_count'] }}/{{ (int) $mRow['master_tp_count'] }}
                            @if ($mRow['progress_tp_pct'] !== null)
                                ({{ $mRow['progress_tp_pct'] }}%)
                            @endif
                        @endif
                    </td>
                    <td>{{ implode(', ', $mRow['covered_tp_codes'] ?? []) ?: '-' }}</td>
                    <td>{{ implode(', ', $mRow['uncovered_tp_codes'] ?? []) ?: '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center muted">Belum ada data progres mapel dan TP pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- 3. REKAP KEJADIAN KEHADIRAN SISWA SAAT KBM -->
    <div style="font-size: 8.4pt; font-weight: bold; color: #0f172a; margin: 6px 0 4px 0;">
        3. Rekap Kejadian Siswa Saat Jam KBM (Izin Pulang / Sakit Sesi / Dispensasi / Alpa Sesi)
    </div>
    <table class="pr-table">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th style="width: 72px;">NIS</th>
                <th style="width: 155px;">Nama Siswa</th>
                <th style="width: 72px;">Kelas</th>
                <th style="width: 48px;">Sakit</th>
                <th style="width: 58px;">Izin Pulang</th>
                <th style="width: 58px;">Dispensasi</th>
                <th style="width: 48px;">Alpa Sesi</th>
                <th style="width: 42px;">Total</th>
                <th>Kejadian Terakhir &amp; Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($studentEventRows as $sRow)
                <tr>
                    <td class="text-center">{{ $loop->iteration }}</td>
                    <td>{{ $sRow['nis'] }}</td>
                    <td class="font-bold">{{ $sRow['nama_lengkap'] }}</td>
                    <td>{{ $sRow['kelas_nama'] }}</td>
                    <td class="text-center">{{ (int) $sRow['sakit_sesi'] }}</td>
                    <td class="text-center font-bold">{{ (int) $sRow['izin_pulang'] }}</td>
                    <td class="text-center">{{ (int) $sRow['izin_kegiatan'] }}</td>
                    <td class="text-center">{{ (int) $sRow['alpa_sesi'] }}</td>
                    <td class="text-center font-bold">{{ (int) $sRow['total_kejadian'] }}</td>
                    <td>{{ $sRow['latest_tanggal'] }} &bull; {{ $sRow['latest_detail'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center muted">
                        Tidak ada catatan kejadian khusus siswa saat jam KBM pada periode ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>

</html>

