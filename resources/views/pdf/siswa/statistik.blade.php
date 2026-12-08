<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Profil Statistik Siswa - {{ $siswa->nama_lengkap }}</title>
    @include('pdf.rapor._styles')
    <style>
        @page {
            size: A4 portrait;
            margin: 9mm 10mm 13mm 10mm;
        }

        body {
            font-size: 7.8pt;
            line-height: 1.32;
        }

        .sp-title {
            text-align: center;
            font-size: 10.5pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #0f172a;
            margin: 6px 0 2px 0;
            text-transform: uppercase;
        }

        .sp-subtitle {
            text-align: center;
            font-size: 7.8pt;
            color: #475569;
            margin-bottom: 8px;
        }

        .sp-meta {
            width: 100%;
            border-collapse: collapse;
            background-color: #f8fafc;
            border-top: 1.2px solid #334155;
            border-bottom: 1px solid #cbd5e1;
            margin-bottom: 8px;
        }

        .sp-meta td {
            padding: 3.5px 6px;
            font-size: 7.5pt;
            vertical-align: top;
        }

        .sp-kpi {
            width: 100%;
            border-collapse: separate;
            border-spacing: 4px 0;
            margin: 0 -4px 8px -4px;
        }

        .sp-kpi td {
            width: 25%;
            background-color: #ffffff;
            border: 0.7px solid #cbd5e1;
            border-radius: 4px;
            padding: 5px 6px;
            text-align: center;
        }

        .sp-kpi-lbl {
            font-size: 6.3pt;
            text-transform: uppercase;
            color: #64748b;
            font-weight: bold;
        }

        .sp-kpi-val {
            font-size: 9.8pt;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }

        .sp-kpi-sub {
            font-size: 6.4pt;
            color: #64748b;
            margin-top: 1px;
        }

        .sp-section {
            font-size: 8.4pt;
            font-weight: bold;
            color: #0f172a;
            margin: 8px 0 4px 0;
            border-left: 3px solid #ea580c;
            padding-left: 6px;
        }

        .sp-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 7px;
        }

        .sp-table th {
            background-color: #1e293b;
            color: #ffffff;
            border: 0.6px solid #334155;
            padding: 3.5px 4px;
            font-size: 7pt;
            font-weight: bold;
            text-align: center;
        }

        .sp-table td {
            border: 0.6px solid #cbd5e1;
            padding: 3px 5px;
            font-size: 7.2pt;
            vertical-align: middle;
        }

        .sp-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        .sp-box {
            border: 0.7px solid #cbd5e1;
            background-color: #fffbeb;
            padding: 5px 7px;
            font-size: 7.4pt;
            margin-bottom: 8px;
        }

        .sp-ok { color: #047857; font-weight: bold; }
        .sp-warn { color: #b45309; font-weight: bold; }
        .sp-danger { color: #b91c1c; font-weight: bold; }
    </style>
</head>

<body>
    @php
        $cumulative = $cumulativeSummary ?? [];
        $presensiCum = $cumulative['presensi'] ?? [];
        $selectedPeriod = $selectedPeriod ?? null;
        $fokusKelas = $selectedPeriod['kelas'] ?? ($kelas ?? null);
    @endphp

    <div class="pdf-page-footer">
        <span class="pdf-page-number"></span>
    </div>

    @include('pdf.rapor._kop', ['kelas' => $fokusKelas])

    <div class="sp-title">Profil Statistik &amp; Perkembangan Belajar Peserta Didik</div>
    <div class="sp-subtitle">
        Fokus Periode: {{ $selectedPeriod['periode_label'] ?? 'Semua Periode' }}
        ({{ $periode === 'mid' ? 'Mid Semester' : 'Semester' }}) &bull;
        Dicetak {{ $printedAt ?? now()->translatedFormat('d F Y H:i') }}
    </div>

    <table class="sp-meta">
        <tr>
            <td style="width: 15%;" class="font-bold muted">Nama Siswa</td>
            <td style="width: 2%;">:</td>
            <td style="width: 33%;" class="font-bold">{{ $siswa->nama_lengkap }}</td>
            <td style="width: 15%;" class="font-bold muted">NIS / NISN</td>
            <td style="width: 2%;">:</td>
            <td style="width: 33%;">{{ $siswa->nis }}{{ $siswa->nisn ? ' / '.$siswa->nisn : '' }}</td>
        </tr>
        <tr>
            <td class="font-bold muted">Kelas Fokus</td>
            <td>:</td>
            <td class="font-bold">
                {{ $fokusKelas ? $fokusKelas->nama_kelas.' ('.$fokusKelas->jenjang_kelas.')' : '-' }}
            </td>
            <td class="font-bold muted">Wali Kelas</td>
            <td>:</td>
            <td>{{ $selectedPeriod['wali_label'] ?? '-' }}</td>
        </tr>
        <tr>
            <td class="font-bold muted">Status Siswa</td>
            <td>:</td>
            <td>{{ $siswa->status }} ({{ $siswa->jenis_kelamin_label }})</td>
            <td class="font-bold muted">Riwayat Tercatat</td>
            <td>:</td>
            <td>{{ (int) ($cumulative['semester_count'] ?? 0) }} Semester &bull; {{ (int) ($cumulative['total_prestasi'] ?? 0) }} Prestasi</td>
        </tr>
    </table>

    <table class="sp-kpi">
        <tr>
            <td>
                <div class="sp-kpi-lbl">Rata Nilai Kumulatif</div>
                <div class="sp-kpi-val" style="color: #c2410c;">
                    {{ ($cumulative['avg_nilai'] ?? null) !== null ? number_format((float) $cumulative['avg_nilai'], 2) : '-' }}
                </div>
                <div class="sp-kpi-sub">{{ (int) ($cumulative['semester_count'] ?? 0) }} Semester</div>
            </td>
            <td>
                <div class="sp-kpi-lbl">Kehadiran Kumulatif</div>
                <div class="sp-kpi-val sp-ok">
                    {{ (int) ($presensiCum['total_catatan'] ?? 0) > 0 ? number_format((float) ($presensiCum['persentase_hadir'] ?? 0), 1).'%' : '-' }}
                </div>
                <div class="sp-kpi-sub">
                    H:{{ (int) ($presensiCum['hadir'] ?? 0) }} T:{{ (int) ($presensiCum['terlambat'] ?? 0) }} I:{{ (int) ($presensiCum['izin'] ?? 0) }} S:{{ (int) ($presensiCum['sakit'] ?? 0) }} A:{{ (int) ($presensiCum['alpa'] ?? 0) }}
                </div>
            </td>
            <td>
                <div class="sp-kpi-lbl">Rata Yaumiyah T2Q</div>
                <div class="sp-kpi-val" style="color: #1d4ed8;">
                    {{ ($cumulative['avg_t2q'] ?? null) !== null ? number_format((float) $cumulative['avg_t2q'], 1) : '-' }}
                </div>
                <div class="sp-kpi-sub">Tingkat: {{ $cumulative['latest_t2q_tingkat'] ?? '-' }}</div>
            </td>
            <td>
                <div class="sp-kpi-lbl">Prestasi &amp; Ekskul</div>
                <div class="sp-kpi-val" style="color: #a16207;">
                    {{ (int) ($cumulative['total_prestasi'] ?? 0) }} / {{ (int) ($cumulative['total_ekskul_unik'] ?? 0) }}
                </div>
                <div class="sp-kpi-sub">Prestasi / Ekskul Unik</div>
            </td>
        </tr>
    </table>

    <!-- TABEL A: TIMELINE LINTAS SEMESTER -->
    <div class="sp-section">A. Jejak Perkembangan Lintas Semester</div>
    <table class="sp-table">
        <thead>
            <tr>
                <th>Periode / TA</th>
                <th>Kelas &amp; Wali</th>
                <th style="width: 58px;">Nilai Rapor</th>
                <th style="width: 85px;">Presensi</th>
                <th style="width: 82px;">T2Q (Ths / Thf)</th>
                <th style="width: 48px;">Ekskul</th>
                <th style="width: 68px;">Keputusan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($timelineRows as $tRow)
                @php
                    $ak = $tRow['akademik'];
                    $pr = $tRow['presensi'];
                    $t2q = $tRow['t2q'];
                    $kep = $tRow['keputusan'];
                @endphp
                <tr>
                    <td class="font-bold">{{ $tRow['periode_label'] }}</td>
                    <td>
                        {{ $tRow['kelas']?->nama_kelas ?? '-' }} ({{ $tRow['kelas']?->jenjang_kelas ?? '-' }})
                        <div class="small muted">{{ $tRow['wali_label'] }}</div>
                    </td>
                    <td class="text-center font-bold">
                        {{ $ak['is_sd'] && $ak['avg_focus'] !== null ? number_format((float) $ak['avg_focus'], 2) : '-' }}
                    </td>
                    <td class="text-center">
                        @if ((int) $pr['total_catatan'] > 0)
                            <span class="sp-ok">{{ number_format((float) $pr['persentase_hadir'], 1) }}%</span>
                            <div class="small muted">H{{ $pr['hadir'] }} T{{ $pr['terlambat'] }} I{{ $pr['izin'] }} S{{ $pr['sakit'] }} A{{ $pr['alpa'] }}</div>
                        @else
                            -
                        @endif
                    </td>
                    <td class="text-center">
                        @if ($t2q['has_t2q'])
                            {{ $t2q['tingkat'] }}
                            <div class="small muted">{{ $t2q['tahsin_avg'] ?? '-' }} / {{ $t2q['tahfizh_avg'] ?? '-' }}</div>
                        @else
                            -
                        @endif
                    </td>
                    <td class="text-center">{{ (int) $tRow['ekskul_count'] }}</td>
                    <td class="text-center">{{ $kep['label'] ?? '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center muted">Belum ada riwayat keanggotaan kelas.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if ($selectedPeriod !== null)
        @if ($selectedPeriod['is_sd'] && $selectedPeriod['subject_rows']->isNotEmpty())
            <div class="sp-section">B. Rincian Nilai Akademik ({{ $selectedPeriod['periode_label'] }})</div>
            <table class="sp-table">
                <thead>
                    <tr>
                        <th style="width: 24px;">No</th>
                        <th>Mata Pelajaran</th>
                        <th style="width: 36px;">KKM</th>
                        <th style="width: 44px;">Mid</th>
                        <th style="width: 48px;">Semester</th>
                        <th style="width: 48px;">Predikat</th>
                        <th style="width: 56px;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($selectedPeriod['subject_rows'] as $idx => $sRow)
                        @php($focusRekap = $sRow['focus'])
                        <tr>
                            <td class="text-center">{{ $idx + 1 }}</td>
                            <td class="font-bold">{{ $sRow['nama_mapel'] }}</td>
                            <td class="text-center">{{ number_format((float) $sRow['kkm'], 0) }}</td>
                            <td class="text-center">{{ $sRow['mid']?->nilai_akhir_rapor !== null ? number_format((float) $sRow['mid']->nilai_akhir_rapor, 1) : '-' }}</td>
                            <td class="text-center font-bold">{{ $sRow['semester']?->nilai_akhir_rapor !== null ? number_format((float) $sRow['semester']->nilai_akhir_rapor, 1) : '-' }}</td>
                            <td class="text-center font-bold">{{ $focusRekap?->predikat_rapor ?? '-' }}</td>
                            <td class="text-center">
                                @if ($focusRekap?->tuntas_kkm === true)
                                    <span class="sp-ok">Tuntas</span>
                                @elseif ($focusRekap?->tuntas_kkm === false)
                                    <span class="sp-danger">Belum</span>
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="sp-section">C. Rincian Presensi Bulanan ({{ $selectedPeriod['periode_label'] }})</div>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>Bulan</th>
                    <th style="width: 30px;">H</th>
                    <th style="width: 30px;">T</th>
                    <th style="width: 30px;">I</th>
                    <th style="width: 30px;">S</th>
                    <th style="width: 30px;">A</th>
                    <th style="width: 52px;">Telat</th>
                    <th style="width: 52px;">% Hadir</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($selectedPeriod['presensi_monthly'] as $mRow)
                    @php($mc = $mRow['counts'])
                    <tr>
                        <td class="font-bold">{{ $mRow['label'] }}</td>
                        <td class="text-center sp-ok">{{ $mc['hadir'] }}</td>
                        <td class="text-center sp-warn">{{ $mc['terlambat'] }}</td>
                        <td class="text-center">{{ $mc['izin'] }}</td>
                        <td class="text-center">{{ $mc['sakit'] }}</td>
                        <td class="text-center sp-danger">{{ $mc['alpa'] }}</td>
                        <td class="text-center">{{ $mc['total_telat_menit'] > 0 ? $mc['total_telat_menit'].' mnt' : '-' }}</td>
                        <td class="text-center font-bold">{{ $mc['persentase_hadir'] }}%</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center muted">Belum ada data presensi pada periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @php($selT2q = $selectedPeriod['t2q'])
        <div class="sp-section">D. Ringkasan T2Q, Ekstrakurikuler &amp; Catatan ({{ $selectedPeriod['periode_label'] }})</div>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>Komponen</th>
                    <th>Ringkasan Capaian</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="width: 28%;" class="font-bold">Tahsin &amp; Tahfizh (T2Q)</td>
                    <td>
                        @if ($selT2q['anggota_t2q'])
                            Tingkat <strong>{{ $selT2q['anggota_t2q']->tingkat ?: '-' }}</strong>
                            &bull; Setoran Tahsin: <strong>{{ $selT2q['tahsin_stat']['total_setoran'] ?? 0 }}x</strong> (Rata: {{ $selT2q['tahsin_stat']['rata_nilai'] ?? '-' }})
                            &bull; Setoran Tahfizh: <strong>{{ $selT2q['tahfizh_stat']['total_setoran'] ?? 0 }}x</strong> (Rata: {{ $selT2q['tahfizh_stat']['rata_nilai'] ?? '-' }})
                            @if ($selT2q['summary']['tahsin_materi'] || $selT2q['summary']['tahfizh_materi'])
                                <br>Materi Rapor:
                                {{ collect([$selT2q['summary']['tahsin_materi'] ? 'Tahsin: '.$selT2q['summary']['tahsin_materi'] : null, $selT2q['summary']['tahfizh_materi'] ? 'Tahfizh: '.$selT2q['summary']['tahfizh_materi'] : null])->filter()->implode(' | ') }}
                            @endif
                        @else
                            Belum terdaftar di kelompok T2Q periode ini.
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="font-bold">Ekstrakurikuler</td>
                    <td>
                        @if ($selectedPeriod['ekstrakurikuler']->isNotEmpty())
                            {{ $selectedPeriod['ekstrakurikuler']->map(fn ($e) => ($e->ekstrakurikuler?->nama_ekstrakurikuler ?? '-').($e->predikat ? " ({$e->predikat})" : ''))->implode(', ') }}
                        @else
                            -
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="font-bold">Prestasi Periode Ini</td>
                    <td>
                        @if ($selectedPeriod['prestasi']->isNotEmpty())
                            {{ $selectedPeriod['prestasi']->map(fn ($p) => ($p->peringkat ? $p->peringkat.' - ' : '').$p->nama_prestasi.' ('.$p->tingkat.')')->implode('; ') }}
                        @else
                            -
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>

        @if ($selectedPeriod['catatan_wali'] && filled($selectedPeriod['catatan_wali']->catatan))
            <div class="sp-box">
                <strong>Catatan Wali Kelas:</strong> {{ $selectedPeriod['catatan_wali']->catatan }}
            </div>
        @endif
    @endif

    @include('pdf.presensi._signature', ['selectedKelas' => $fokusKelas])
</body>

</html>

