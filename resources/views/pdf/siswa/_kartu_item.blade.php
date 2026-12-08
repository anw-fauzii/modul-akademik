@php
    $s = $card['siswa'];
    $kelasCard = $card['kelas'];
    $sekolahCard = $card['sekolah'];
    $theme = $card['theme'];
    $jenjang = $card['jenjang'];
    $face = $face ?? 'front';
    $yayasanNama = $sekolahCard?->nama_yayasan ?: 'YAYASAN PRIMA INSANI';
    $sekolahNama = $sekolahCard?->nama_sekolah ?: ($jenjang !== 'YAYASAN' ? "{$jenjang} PRIMA INSANI" : 'SEKOLAH PRIMA INSANI');
    $kelasLabel = $kelasCard ? $kelasCard->nama_kelas.' ('.$kelasCard->jenjang_kelas.')' : $jenjang;
    $isWebPreview = (bool) ($isWebPreview ?? false);

    $namaStr = trim((string) $s->nama_lengkap);
    $namaLen = mb_strlen($namaStr);
    $sekolahLen = mb_strlen(trim((string) $sekolahNama));

    if ($isWebPreview) {
        $nameFontCss = match (true) {
            $namaLen > 34 => 'font-size: 8.4px;',
            $namaLen > 24 => 'font-size: 9.2px;',
            $namaLen > 18 => 'font-size: 9.8px;',
            default => 'font-size: 10.5px;',
        };
        $schoolFontCss = $sekolahLen > 28 ? 'font-size: 8.2px;' : 'font-size: 9.5px;';
    } else {
        $nameFontCss = match (true) {
            $namaLen > 34 => 'font-size: 5.2pt;',
            $namaLen > 24 => 'font-size: 5.8pt;',
            $namaLen > 18 => 'font-size: 6.3pt;',
            default => 'font-size: 7pt;',
        };
        $schoolFontCss = $sekolahLen > 28 ? 'font-size: 5.5pt;' : 'font-size: 6.4pt;';
    }
@endphp

@if ($face === 'front')
    <div class="kp-card kp-card-front" style="border-color: {{ $theme['primary'] }};">
        <!-- TOP HEADER BAND -->
        <div class="kp-front-header" style="background-color: {{ $theme['primary'] }};">
            <table class="kp-layout-tbl">
                <tr>
                    @if (! empty($card['logo_data_uri']))
                        <td style="width: 10.5mm; vertical-align: middle; padding-right: 1.2mm;">
                            <img src="{{ $card['logo_data_uri'] }}" alt="Logo" class="kp-hdr-logo">
                        </td>
                    @endif
                    <td style="vertical-align: middle; text-align: left;">
                        <div class="kp-hdr-yayasan">{{ strtoupper($yayasanNama) }}</div>
                        <div class="kp-hdr-sekolah" style="{{ $schoolFontCss }}">{{ strtoupper($sekolahNama) }}</div>
                    </td>
                    <td style="width: 18mm; vertical-align: middle; text-align: right; white-space: nowrap;">
                        <span class="kp-hdr-tag" style="background-color: {{ $theme['accent'] }};">KARTU PELAJAR</span>
                    </td>
                </tr>
            </table>
        </div>

        <!-- BODY -->
        <div class="kp-front-body">
            <table class="kp-layout-tbl">
                <tr>
                    <!-- FOTO -->
                    <td style="width: 18.5mm; vertical-align: top; padding-right: 1.8mm;">
                        @if (! empty($card['avatar_data_uri']))
                            <img src="{{ $card['avatar_data_uri'] }}" alt="{{ $s->nama_lengkap }}" class="kp-photo" style="border-color: {{ $theme['accent'] }};">
                        @else
                            <table class="kp-photo-fallback-tbl" style="background-color: {{ $theme['light'] }}; border-color: {{ $theme['accent'] }}; color: {{ $theme['primary'] }};">
                                <tr>
                                    <td>{{ $s->inisial_nama }}</td>
                                </tr>
                            </table>
                        @endif
                    </td>

                    <!-- DATA IDENTITAS -->
                    <td style="vertical-align: top; padding-right: 1.2mm;">
                        <div class="kp-student-name" style="{{ $nameFontCss }} color: #0f172a;">{{ $namaStr }}</div>
                        <div class="kp-student-nis" style="color: {{ $theme['primary'] }};">
                            NIS: {{ $s->nis }}{{ $s->nisn ? ' | NISN: '.$s->nisn : '' }}
                        </div>

                        <table class="kp-meta-tbl">
                            <tr>
                                <td class="kp-meta-lbl">TTL</td>
                                <td class="kp-meta-sep">:</td>
                                <td class="kp-meta-val">{{ $card['ttl_label'] }}</td>
                            </tr>
                            <tr>
                                <td class="kp-meta-lbl">Kelas</td>
                                <td class="kp-meta-sep">:</td>
                                <td class="kp-meta-val">{{ $kelasLabel }}</td>
                            </tr>
                            <tr>
                                <td class="kp-meta-lbl">Kelamin</td>
                                <td class="kp-meta-sep">:</td>
                                <td class="kp-meta-val">{{ $s->jenis_kelamin_label }}</td>
                            </tr>
                            <tr>
                                <td class="kp-meta-lbl">Alamat</td>
                                <td class="kp-meta-sep">:</td>
                                <td class="kp-meta-val">{{ $card['alamat_singkat'] }}</td>
                            </tr>
                        </table>
                    </td>

                    <!-- QR CODE NIS -->
                    <td style="width: 15.8mm; vertical-align: middle; text-align: center;">
                        <div class="kp-qr-box" style="border-color: {{ $theme['badge'] }};">
                            @if ($isWebPreview && ! empty($card['qr_svg']))
                                <div class="kp-qr-svg">{!! $card['qr_svg'] !!}</div>
                            @elseif (! empty($card['qr_data_uri']))
                                <img src="{{ $card['qr_data_uri'] }}" alt="QR NIS {{ $s->nis }}" class="kp-qr-img">
                            @endif
                            <div class="kp-qr-caption">{{ $s->nis }}</div>
                        </div>
                    </td>
                </tr>
            </table>
        </div>

        <!-- FOOTER -->
        <div class="kp-front-footer" style="background-color: {{ $theme['light'] }}; border-top-color: {{ $theme['badge'] }};">
            <table class="kp-layout-tbl">
                <tr>
                    <td style="text-align: left; color: #475569;">
                        Berlaku selama menjadi peserta didik aktif
                    </td>
                    <td style="text-align: right; font-weight: bold; color: {{ $theme['primary'] }};">
                        {{ $card['tahun_ajaran'] ? 'TA '.$card['tahun_ajaran']->nama_tahun_ajaran : 'PION AKADEMIK' }}
                    </td>
                </tr>
            </table>
        </div>
    </div>
@else
    <div class="kp-card kp-card-back" style="border-color: {{ $theme['primary'] }};">
        <div class="kp-back-header" style="background-color: {{ $theme['primary'] }};">
            TATA TERTIB &amp; IDENTITAS RESMI SEKOLAH
        </div>

        <div class="kp-back-body">
            <div class="kp-rules-title" style="color: {{ $theme['primary'] }};">Ketentuan Penggunaan Kartu:</div>
            <ol class="kp-rules-list">
                <li>Kartu ini adalah bukti identitas resmi peserta didik {{ $sekolahNama }}.</li>
                <li>Wajib dibawa saat mengikuti KBM, ujian sekolah, dan kegiatan resmi sekolah.</li>
                <li>Dilarang dipindahtangankan; jika rusak atau hilang harap segera melapor ke Tata Usaha.</li>
                <li>Apabila menemukan kartu ini, mohon berkenan mengembalikan ke alamat sekolah berikut:</li>
            </ol>

            <div class="kp-school-box" style="background-color: {{ $theme['light'] }}; border-color: {{ $theme['badge'] }};">
                <div style="font-weight: bold; color: #0f172a;">{{ $sekolahNama }}</div>
                <div style="color: #475569;">{{ $sekolahCard?->alamat_lengkap ?: 'Garut, Jawa Barat' }}</div>
                @if ($sekolahCard?->telepon || $sekolahCard?->website)
                    <div style="color: #475569;">
                        {{ collect([$sekolahCard?->telepon ? 'Telp. '.$sekolahCard->telepon : null, $sekolahCard?->website ?: null])->filter()->implode(' | ') }}
                    </div>
                @endif
            </div>

            <table class="kp-layout-tbl kp-back-sign">
                <tr>
                    <td style="width: 46%; vertical-align: bottom;">
                        <div class="kp-back-nis-note">NIS: <strong>{{ $s->nis }}</strong></div>
                    </td>
                    <td style="width: 54%; text-align: right; vertical-align: bottom;">
                        <div>{{ $card['issued_line'] }}</div>
                        <div>{{ $card['kepsek_jabatan'] }},</div>
                        <div style="height: 4mm;"></div>
                        <div style="font-weight: bold; color: #0f172a; text-decoration: underline;">{{ $card['kepsek_nama'] }}</div>
                        <div style="color: #64748b;">NIPY. {{ $card['kepsek_nipy'] }}</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>
@endif
