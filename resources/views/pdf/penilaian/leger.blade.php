<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Leger Nilai & Rekap Rapor ({{ $periodeLabel }}) - {{ $kelas->nama_kelas }}</title>
    @include('pdf.rapor._styles')
    <style>
        @page {
            size: A4 landscape;
            margin: 8mm 8mm 12mm 8mm;
        }

        body {
            font-size: 7.5pt;
            line-height: 1.3;
        }

        .leger-title {
            text-align: center;
            font-size: 10.5pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #0f172a;
            margin: 6px 0 2px 0;
            text-transform: uppercase;
        }

        .leger-subtitle {
            text-align: center;
            font-size: 8pt;
            color: #475569;
            margin-bottom: 8px;
        }

        .leger-meta {
            width: 100%;
            border-collapse: collapse;
            background-color: #f8fafc;
            border-top: 1.2px solid #334155;
            border-bottom: 1px solid #cbd5e1;
            margin-bottom: 8px;
        }

        .leger-meta td {
            padding: 3.5px 7px;
            font-size: 7.5pt;
            vertical-align: top;
        }

        .leger-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .leger-table th {
            background-color: #1e293b;
            color: #ffffff;
            border: 0.6px solid #334155;
            padding: 4px 3px;
            font-size: 6.8pt;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
        }

        .leger-table td {
            border: 0.6px solid #cbd5e1;
            padding: 3.5px 4px;
            font-size: 7pt;
            vertical-align: middle;
        }

        .leger-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        .leger-summary-row td {
            background-color: #e2e8f0 !important;
            font-weight: bold;
            color: #0f172a;
            border-top: 1.2px solid #475569;
        }

        .cell-remedial {
            background-color: #fef2f2;
            color: #b91c1c;
            font-weight: bold;
        }

        .text-nowrap {
            white-space: nowrap;
        }
    </style>
</head>

<body>
    <div class="pdf-page-footer">
        <span class="pdf-page-number"></span>
    </div>

    @php
        $namaSekolah = $sekolah?->nama_sekolah ?: (strtoupper((string) $kelas->jenjang_kelas).' Prima Insani');
        $taLabel = $tahunAjaran?->nama_tahun_ajaran ?? '-';
        $semesterText = $tahunAjaran?->semester === '2' ? 'Genap' : 'Ganjil';
        $waliNama = $kelas->relationLoaded('waliKelas') && $kelas->waliKelas
            ? $kelas->waliKelas->nama_gelar
            : ($kelas->karyawan_nipy ?: '-');
        $waliNipy = $kelas->karyawan_nipy ?: '-';
        $kepsekNama = $titimangsa?->kepala_sekolah_nama_tampil ?: '........................................';
        $kepsekNipy = $titimangsa?->kepala_sekolah_nipy ?: '-';
        $kepsekJabatan = $titimangsa?->jabatan_kepala_sekolah ?: 'Kepala Sekolah';
        $kotaFallback = $sekolah?->kabupaten ?: '....................';
        $titimangsaLine = $titimangsa?->titimangsa_label ?: "{$kotaFallback}, ....................";

        $totalSakit = 0;
        $totalIzin = 0;
        $totalAlpa = 0;
        $decidedCount = 0;
        foreach ($rows as $r) {
            $totalSakit += (int) ($r['presensi']['sakit'] ?? 0);
            $totalIzin += (int) ($r['presensi']['izin'] ?? 0);
            $totalAlpa += (int) ($r['presensi']['alpa'] ?? 0);
            if (($r['keputusan'] ?? null) instanceof \App\Models\Admin\Penilaian\KeputusanKenaikanKelas) {
                $decidedCount++;
            }
        }
    @endphp

    @include('pdf.rapor._kop')

    <div class="leger-title">Leger Nilai &amp; Rekapitulasi Rapor Peserta Didik</div>
    <div class="leger-subtitle">
        Semester {{ $semesterText }} ({{ $periodeLabel }}) &bull; Tahun Pelajaran {{ $taLabel }}
    </div>

    <table class="leger-meta">
        <tr>
            <td style="width: 14%;" class="font-bold muted">Sekolah / Unit</td>
            <td style="width: 2%;">:</td>
            <td style="width: 34%;" class="font-bold">{{ $namaSekolah }}</td>
            <td style="width: 14%;" class="font-bold muted">Wali Kelas</td>
            <td style="width: 2%;">:</td>
            <td style="width: 34%;">{{ $waliNama }}</td>
        </tr>
        <tr>
            <td class="font-bold muted">Kelas / Jenjang</td>
            <td>:</td>
            <td class="font-bold">{{ $kelas->nama_kelas }} ({{ strtoupper((string) $kelas->jenjang_kelas) }})</td>
            <td class="font-bold muted">Ringkasan Kelas</td>
            <td>:</td>
            <td>
                {{ $summaryStats['total_siswa'] ?? 0 }} Siswa
                @if ($isSd)
                    &bull; {{ $summaryStats['total_mapel'] ?? 0 }} Mapel
                    @if (($summaryStats['class_average'] ?? null) !== null)
                        &bull; Rata Kelas: <strong>{{ number_format((float) $summaryStats['class_average'], 2) }}</strong>
                    @endif
                @endif
            </td>
        </tr>
    </table>

    <table class="leger-table">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th style="width: 58px;">NIS</th>
                <th style="min-width: 115px;">Nama Peserta Didik</th>
                <th style="width: 22px;">L/P</th>
                @if ($isSd)
                    @foreach ($mapels as $mp)
                        <th>{{ strtoupper(trim((string) ($mp->singkatan ?: \Illuminate\Support\Str::limit($mp->nama_mata_pelajaran, 8, '')))) }}</th>
                    @endforeach
                    <th style="width: 36px;">Jml</th>
                    <th style="width: 36px;">Rata</th>
                    <th style="width: 28px;">Rank</th>
                    <th style="width: 36px;">KKM</th>
                @endif
                <th style="min-width: 72px;">T2Q</th>
                <th style="min-width: 85px;">Ekstrakurikuler</th>
                <th style="width: 20px;">S</th>
                <th style="width: 20px;">I</th>
                <th style="width: 20px;">A</th>
                @if ($showKeputusan)
                    <th style="min-width: 82px;">Keputusan</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $idx => $row)
                @php
                    $siswa = $row['siswa'] ?? null;
                    $anggota = $row['anggota'];
                    $presensi = $row['presensi'] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
                    $keputusan = $row['keputusan'] ?? null;
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="text-center text-nowrap">{{ $siswa?->nis ?? $anggota->siswa_nis ?? '-' }}</td>
                    <td class="font-bold">{{ $siswa?->nama_lengkap ?? $anggota->siswa_nis ?? '-' }}</td>
                    <td class="text-center">{{ $siswa?->jenis_kelamin ?: '-' }}</td>
                    @if ($isSd)
                        @foreach ($mapels as $mp)
                            @php
                                $cell = $row['scores_by_mapel'][$mp->id] ?? ['nilai' => null, 'tuntas' => null];
                                $nilai = $cell['nilai'] ?? null;
                                $isRemedial = $nilai !== null && ($cell['tuntas'] ?? null) === false;
                            @endphp
                            <td class="text-center {{ $isRemedial ? 'cell-remedial' : '' }}">
                                {{ $nilai !== null ? number_format((float) $nilai, 1) : '-' }}
                            </td>
                        @endforeach
                        <td class="text-center font-bold">
                            {{ $row['jumlah_nilai'] !== null ? number_format((float) $row['jumlah_nilai'], 1) : '-' }}
                        </td>
                        <td class="text-center font-bold">
                            {{ $row['rata_rapor'] !== null ? number_format((float) $row['rata_rapor'], 2) : '-' }}
                        </td>
                        <td class="text-center font-bold">{{ $row['rank'] ?? '-' }}</td>
                        <td class="text-center">
                            {{ ($row['scored_count'] ?? 0) > 0 ? "{$row['tuntas_count']}/{$row['scored_count']}" : '-' }}
                        </td>
                    @endif
                    <td>{{ $row['t2q_summary'] ?? '-' }}</td>
                    <td>{{ $row['ekskul_summary'] ?? '-' }}</td>
                    <td class="text-center">{{ (int) ($presensi['sakit'] ?? 0) }}</td>
                    <td class="text-center">{{ (int) ($presensi['izin'] ?? 0) }}</td>
                    <td class="text-center">{{ (int) ($presensi['alpa'] ?? 0) }}</td>
                    @if ($showKeputusan)
                        <td class="font-bold">
                            {{ $keputusan instanceof \App\Models\Admin\Penilaian\KeputusanKenaikanKelas ? $keputusan->formatDecisionStatement() : 'Belum Ditentukan' }}
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 9 + ($isSd ? $mapels->count() + 4 : 0) + ($showKeputusan ? 1 : 0) }}" class="text-center muted" style="padding: 18px;">
                        Belum ada siswa terdaftar di kelas {{ $kelas->nama_kelas }}.
                    </td>
                </tr>
            @endforelse

            @if ($rows !== [])
                <tr class="leger-summary-row">
                    <td colspan="4" class="text-right">Rata-Rata / Total Kelas</td>
                    @if ($isSd)
                        @foreach ($mapels as $mp)
                            @php($avgMp = $mapelAverages[$mp->id] ?? null)
                            <td class="text-center">{{ $avgMp !== null ? number_format((float) $avgMp, 1) : '-' }}</td>
                        @endforeach
                        <td class="text-center">-</td>
                        <td class="text-center">
                            {{ ($summaryStats['class_average'] ?? null) !== null ? number_format((float) $summaryStats['class_average'], 2) : '-' }}
                        </td>
                        <td class="text-center">-</td>
                        <td class="text-center">-</td>
                    @endif
                    <td class="text-center">-</td>
                    <td class="text-center">-</td>
                    <td class="text-center">{{ $totalSakit }}</td>
                    <td class="text-center">{{ $totalIzin }}</td>
                    <td class="text-center">{{ $totalAlpa }}</td>
                    @if ($showKeputusan)
                        <td class="text-center">{{ $decidedCount }}/{{ count($rows) }}</td>
                    @endif
                </tr>
            @endif
        </tbody>
    </table>

    <div class="ttd-wrap" style="margin-top: 10px;">
        <table class="ttd-table">
            <tr>
                <td style="width: 38%;">
                    <div>Mengetahui,</div>
                    <div>{{ $kepsekJabatan }}</div>
                    <div class="ttd-space" style="height: 40px;"></div>
                    <div class="ttd-name">{{ $kepsekNama }}</div>
                    <div class="small muted">NIPY. {{ $kepsekNipy }}</div>
                </td>
                <td style="width: 24%;"></td>
                <td style="width: 38%;">
                    <div>{{ $titimangsaLine }}</div>
                    <div>Wali Kelas</div>
                    <div class="ttd-space" style="height: 40px;"></div>
                    <div class="ttd-name">{{ $waliNama }}</div>
                    <div class="small muted">NIPY. {{ $waliNipy }}</div>
                </td>
            </tr>
        </table>
    </div>
</body>

</html>
