@php
    $waliNama = $selectedKelas && $selectedKelas->relationLoaded('waliKelas') && $selectedKelas->waliKelas
        ? $selectedKelas->waliKelas->nama_gelar
        : ($selectedKelas?->karyawan_nipy ?: null);
    $waliNipy = $selectedKelas?->karyawan_nipy ?: '-';
    $kepsekNama = $titimangsa?->kepala_sekolah_nama_tampil ?: '........................................';
    $kepsekNipy = $titimangsa?->kepala_sekolah_nipy ?: '-';
    $kepsekJabatan = $titimangsa?->jabatan_kepala_sekolah ?: 'Kepala Sekolah';
    $kotaFallback = $sekolah?->kabupaten ?: 'Garut';
    $titimangsaLine = $titimangsa?->titimangsa_label ?: "{$kotaFallback}, ".now()->translatedFormat('d F Y');
@endphp

<div class="ttd-wrap" style="margin-top: 10px;">
    <table class="ttd-table">
        <tr>
            <td style="width: 38%;">
                <div>Mengetahui,</div>
                <div>{{ $kepsekJabatan }}</div>
                <div class="ttd-space" style="height: 38px;"></div>
                <div class="ttd-name">{{ $kepsekNama }}</div>
                <div class="small muted">NIPY. {{ $kepsekNipy }}</div>
            </td>
            <td style="width: 24%;"></td>
            <td style="width: 38%;">
                <div>{{ $titimangsaLine }}</div>
                <div>{{ $waliNama ? 'Wali Kelas' : 'Bagian Akademik / Tata Usaha' }}</div>
                <div class="ttd-space" style="height: 38px;"></div>
                <div class="ttd-name">{{ $waliNama ?: '........................................' }}</div>
                <div class="small muted">
                    @if ($waliNama)
                        NIPY. {{ $waliNipy }}
                    @else
                        Dicetak {{ $printedAt ?? now()->translatedFormat('d F Y H:i') }}
                    @endif
                </div>
            </td>
        </tr>
    </table>
</div>

