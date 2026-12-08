<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Kartu Pelajar - Yayasan Prima Insani</title>
    <style>
        @if ($format === \App\Services\Admin\DataMaster\KartuPelajarService::FORMAT_CR80)
            @page {
                size: 85.6mm 54mm;
                margin: 0;
            }
        @else
            @page {
                size: A4 portrait;
                margin: 8mm 10mm;
            }
        @endif

        * {
            box-sizing: border-box;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            margin: 0;
            padding: 0;
            color: #0f172a;
            font-size: 6.8pt;
        }

        .kp-page-break {
            page-break-after: always;
        }

        .kp-sheet-note {
            font-size: 7.2pt;
            color: #475569;
            margin-bottom: 4mm;
            border-bottom: 0.5pt solid #cbd5e1;
            padding-bottom: 1.5mm;
        }

        .kp-grid-tbl {
            width: 100%;
            border-collapse: separate;
            border-spacing: 5mm 4.5mm;
        }

        .kp-grid-cell {
            width: 87.6mm;
            padding: 1mm;
            border: 0.4pt dashed #94a3b8;
            vertical-align: top;
        }

        .kp-grid-cell-empty {
            width: 87.6mm;
            padding: 1mm;
        }

        .kp-cr80-wrap {
            width: 85.6mm;
            height: 54mm;
            overflow: hidden;
        }

        .kp-card {
            width: 85.6mm;
            height: 54mm;
            border: 0.8pt solid #ea580c;
            border-radius: 2.5mm;
            overflow: hidden;
            position: relative;
            background-color: #ffffff;
        }

        .kp-layout-tbl {
            width: 100%;
            border-collapse: collapse;
        }

        .kp-front-header {
            padding: 1.3mm 2.2mm;
            color: #ffffff;
        }

        .kp-hdr-logo {
            height: 6.2mm;
            width: auto;
            background: #ffffff;
            border-radius: 1.2mm;
            padding: 0.4mm;
            display: block;
        }

        .kp-hdr-yayasan {
            font-size: 5pt;
            letter-spacing: 0.25px;
            opacity: 0.92;
            line-height: 1.1;
        }

        .kp-hdr-sekolah {
            font-size: 6pt;
            font-weight: bold;
            line-height: 1.12;
        }

        .kp-hdr-tag {
            display: inline-block;
            padding: 0.7mm 1.3mm;
            border-radius: 1mm;
            font-size: 4.8pt;
            font-weight: bold;
            color: #ffffff;
            letter-spacing: 0.2px;
            white-space: nowrap;
        }

        .kp-front-body {
            padding: 1.5mm 2.2mm 1mm 2.2mm;
        }

        .kp-photo {
            width: 16.5mm;
            height: 22mm;
            object-fit: cover;
            border: 0.8pt solid #f97316;
            border-radius: 1.5mm;
            display: block;
        }

        .kp-photo-fallback-tbl {
            width: 16.5mm;
            height: 22mm;
            border: 0.8pt solid #f97316;
            border-radius: 1.5mm;
            border-collapse: collapse;
        }

        .kp-photo-fallback-tbl td {
            text-align: center;
            vertical-align: middle;
            font-size: 13pt;
            font-weight: bold;
        }

        .kp-student-name {
            font-size: 6.8pt;
            font-weight: bold;
            text-transform: uppercase;
            line-height: 1.14;
            margin-bottom: 0.5mm;
        }

        .kp-student-nis {
            font-size: 5.2pt;
            font-weight: bold;
            margin-bottom: 1mm;
            white-space: nowrap;
        }

        .kp-meta-tbl {
            width: 100%;
            border-collapse: collapse;
        }

        .kp-meta-tbl td {
            font-size: 5.1pt;
            line-height: 1.18;
            vertical-align: top;
            padding: 0.2mm 0;
        }

        .kp-meta-lbl {
            width: 10.5mm;
            color: #64748b;
            font-weight: bold;
            white-space: nowrap;
        }

        .kp-meta-sep {
            width: 1.8mm;
            color: #64748b;
        }

        .kp-meta-val {
            color: #1e293b;
        }

        .kp-qr-box {
            border: 0.6pt solid #fed7aa;
            border-radius: 1.5mm;
            padding: 0.8mm;
            background-color: #ffffff;
        }

        .kp-qr-img {
            width: 13.5mm;
            height: 13.5mm;
            display: block;
            margin: 0 auto;
        }

        .kp-qr-caption {
            font-size: 4.8pt;
            font-weight: bold;
            color: #334155;
            margin-top: 0.4mm;
        }

        .kp-front-footer {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            padding: 1mm 2.2mm;
            border-top: 0.5pt solid #fed7aa;
            font-size: 5pt;
        }

        .kp-back-header {
            padding: 1.8mm 2.5mm;
            color: #ffffff;
            font-size: 6.4pt;
            font-weight: bold;
            text-align: center;
            letter-spacing: 0.3px;
        }

        .kp-back-body {
            padding: 2mm 2.8mm;
        }

        .kp-rules-title {
            font-size: 6pt;
            font-weight: bold;
            margin-bottom: 0.8mm;
        }

        .kp-rules-list {
            margin: 0 0 1.8mm 0;
            padding-left: 3.4mm;
            font-size: 5.3pt;
            line-height: 1.3;
            color: #334155;
        }

        .kp-school-box {
            border: 0.5pt solid #fed7aa;
            border-radius: 1.2mm;
            padding: 1.2mm 1.8mm;
            font-size: 5.3pt;
            line-height: 1.26;
            margin-bottom: 1.5mm;
        }

        .kp-back-sign td {
            font-size: 5.2pt;
            line-height: 1.22;
            color: #334155;
        }

        .kp-back-nis-note {
            font-size: 5.6pt;
            color: #475569;
            background-color: #f8fafc;
            border: 0.4pt solid #cbd5e1;
            border-radius: 1mm;
            padding: 0.8mm 1.5mm;
            display: inline-block;
        }
    </style>
</head>

<body>
    @if ($format === \App\Services\Admin\DataMaster\KartuPelajarService::FORMAT_CR80)
        @foreach ($cards as $card)
            <div class="kp-cr80-wrap">
                @include('pdf.siswa._kartu_item', ['card' => $card, 'face' => 'front'])
            </div>

            @if ($side !== \App\Services\Admin\DataMaster\KartuPelajarService::SIDE_FRONT)
                <div class="kp-page-break"></div>
                <div class="kp-cr80-wrap">
                    @include('pdf.siswa._kartu_item', ['card' => $card, 'face' => 'back'])
                </div>
            @endif

            @if (! $loop->last)
                <div class="kp-page-break"></div>
            @endif
        @endforeach
    @elseif ($side === \App\Services\Admin\DataMaster\KartuPelajarService::SIDE_FOLD)
        @foreach ($cards->chunk(4) as $chunk)
            <div class="kp-sheet-note">
                <strong>Kartu Pelajar PION (A4 Siap Lipat/Potong)</strong> &bull;
                Depan &amp; Belakang berdampingan (ukuran kartu 85.6&times;54mm) &bull;
                Dicetak {{ $printedAt }}
            </div>

            <table class="kp-grid-tbl">
                @foreach ($chunk as $card)
                    <tr>
                        <td class="kp-grid-cell">
                            @include('pdf.siswa._kartu_item', ['card' => $card, 'face' => 'front'])
                        </td>
                        <td class="kp-grid-cell">
                            @include('pdf.siswa._kartu_item', ['card' => $card, 'face' => 'back'])
                        </td>
                    </tr>
                @endforeach
            </table>

            @if (! $loop->last)
                <div class="kp-page-break"></div>
            @endif
        @endforeach
    @else
        @foreach ($cards->chunk(8) as $chunk)
            @php($rows = $chunk->values()->chunk(2))
            <div class="kp-sheet-note">
                <strong>Kartu Pelajar PION — Sisi Depan (A4 8 Kartu/Halaman)</strong> &bull;
                Potong mengikuti garis putus-putus &bull; Dicetak {{ $printedAt }}
            </div>

            <table class="kp-grid-tbl">
                @foreach ($rows as $pair)
                    @php($items = $pair->values())
                    <tr>
                        <td class="kp-grid-cell">
                            @include('pdf.siswa._kartu_item', ['card' => $items[0], 'face' => 'front'])
                        </td>
                        @if (isset($items[1]))
                            <td class="kp-grid-cell">
                                @include('pdf.siswa._kartu_item', ['card' => $items[1], 'face' => 'front'])
                            </td>
                        @else
                            <td class="kp-grid-cell-empty"></td>
                        @endif
                    </tr>
                @endforeach
            </table>

            @if ($side === \App\Services\Admin\DataMaster\KartuPelajarService::SIDE_DUPLEX)
                <div class="kp-page-break"></div>
                <div class="kp-sheet-note">
                    <strong>Kartu Pelajar PION — Sisi Belakang Mirrored (Untuk Cetak Duplex Bolak-Balik)</strong> &bull;
                    Posisi kolom dibalik otomatis agar sejajar dengan Sisi Depan &bull; Dicetak {{ $printedAt }}
                </div>

                <table class="kp-grid-tbl">
                    @foreach ($rows as $pair)
                        @php($items = $pair->values())
                        <tr>
                            @if (isset($items[1]))
                                <td class="kp-grid-cell">
                                    @include('pdf.siswa._kartu_item', ['card' => $items[1], 'face' => 'back'])
                                </td>
                            @else
                                <td class="kp-grid-cell-empty"></td>
                            @endif
                            <td class="kp-grid-cell">
                                @include('pdf.siswa._kartu_item', ['card' => $items[0], 'face' => 'back'])
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif

            @if (! $loop->last)
                <div class="kp-page-break"></div>
            @endif
        @endforeach
    @endif
</body>

</html>

