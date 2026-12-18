@extends('layouts.appui')

@section('title')
    <title>Cetak Kartu Pelajar - PION Yayasan Prima Insani</title>
@endsection

@pushOnce('css')
    <style>
        .kp-ui-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
            padding: 1.15rem 1.25rem;
            margin-bottom: 1rem;
        }

        .kp-preview-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
        }

        .kp-preview-stage {
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 12px;
            padding: 0.85rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            overflow-x: auto;
        }

        .kp-preview-stage .kp-card {
            width: 324px;
            height: 204px;
            border: 2px solid #ea580c;
            border-radius: 10px;
            overflow: hidden;
            position: relative;
            background: #ffffff;
            font-size: 10px;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.12);
        }

        .kp-preview-stage .kp-layout-tbl {
            width: 100%;
            border-collapse: collapse;
        }

        .kp-preview-stage .kp-front-header {
            padding: 5px 9px;
            color: #ffffff;
        }

        .kp-preview-stage .kp-hdr-logo {
            height: 24px;
            width: auto;
            background: #ffffff;
            border-radius: 4px;
            padding: 2px;
            display: block;
        }

        .kp-preview-stage .kp-hdr-yayasan {
            font-size: 7px;
            opacity: 0.92;
            line-height: 1.12;
        }

        .kp-preview-stage .kp-hdr-sekolah {
            font-size: 8.5px;
            font-weight: 800;
            line-height: 1.15;
        }

        .kp-preview-stage .kp-hdr-tag {
            display: inline-block;
            padding: 3px 6px;
            border-radius: 4px;
            font-size: 7px;
            font-weight: 800;
            color: #ffffff;
            white-space: nowrap;
        }

        .kp-preview-stage .kp-front-body {
            padding: 6px 9px;
        }

        .kp-preview-stage .kp-photo,
        .kp-preview-stage .kp-photo-fallback-tbl {
            width: 60px;
            height: 80px;
            object-fit: cover;
            border: 2px solid #f97316;
            border-radius: 6px;
            border-collapse: collapse;
        }

        .kp-preview-stage .kp-photo-fallback-tbl td {
            text-align: center;
            vertical-align: middle;
            font-size: 20px;
            font-weight: 800;
        }

        .kp-preview-stage .kp-student-name {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            line-height: 1.15;
            margin-bottom: 2px;
        }

        .kp-preview-stage .kp-student-nis {
            font-size: 8px;
            font-weight: 700;
            margin-bottom: 4px;
            white-space: nowrap;
        }

        .kp-preview-stage .kp-meta-tbl {
            width: 100%;
            border-collapse: collapse;
        }

        .kp-preview-stage .kp-meta-tbl td {
            font-size: 7.8px;
            line-height: 1.24;
            vertical-align: top;
            padding: 1px 0;
        }

        .kp-preview-stage .kp-meta-lbl {
            width: 40px;
            color: #64748b;
            font-weight: 700;
            white-space: nowrap;
        }

        .kp-preview-stage .kp-meta-sep {
            width: 8px;
            color: #64748b;
        }

        .kp-preview-stage .kp-qr-box {
            border: 1px solid #fed7aa;
            border-radius: 6px;
            padding: 4px;
            background: #ffffff;
        }

        .kp-preview-stage .kp-qr-svg svg {
            width: 54px;
            height: 54px;
            display: block;
            margin: 0 auto;
        }

        .kp-preview-stage .kp-qr-caption {
            font-size: 7.5px;
            font-weight: 700;
            color: #334155;
            margin-top: 2px;
        }

        .kp-preview-stage .kp-front-footer {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            padding: 4px 10px;
            border-top: 1px solid #fed7aa;
            font-size: 7.5px;
        }

        .kp-preview-stage .kp-back-header {
            padding: 7px 10px;
            color: #ffffff;
            font-size: 8.5px;
            font-weight: 800;
            text-align: center;
        }

        .kp-preview-stage .kp-back-body {
            padding: 8px 11px;
        }

        .kp-preview-stage .kp-rules-title {
            font-size: 8.5px;
            font-weight: 800;
            margin-bottom: 3px;
        }

        .kp-preview-stage .kp-rules-list {
            margin: 0 0 7px 0;
            padding-left: 14px;
            font-size: 7.6px;
            line-height: 1.32;
            color: #334155;
        }

        .kp-preview-stage .kp-school-box {
            border: 1px solid #fed7aa;
            border-radius: 5px;
            padding: 5px 7px;
            font-size: 7.6px;
            line-height: 1.3;
            margin-bottom: 6px;
        }

        .kp-preview-stage .kp-back-sign td {
            font-size: 7.4px;
            line-height: 1.25;
            color: #334155;
        }

        .kp-preview-stage .kp-back-nis-note {
            font-size: 8px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 3px 6px;
            display: inline-block;
        }

        @media (max-width: 991.98px) {
            .kp-preview-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
@endPushOnce

@section('content')
    @php
        $students = $students ?? collect();
        $filters = $filters ?? ['tahun_ajaran_id' => '', 'kelas_id' => '', 'angkatan_id' => '', 'jenjang' => '', 'status' => 'Aktif', 'search' => '', 'show_all' => false, 'format' => 'a4_grid', 'side' => 'fold'];
        $filters['angkatan_id'] ??= '';
        $angkatanFilterOptions = $angkatanOptions ?? collect();
        $hasExplicitFilter = (bool) ($hasExplicitFilter ?? false);
        $previewCard = $previewCard ?? null;
    @endphp

    <div class="app-main__inner">
        <!-- HEADER -->
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="fa fa-id-card" style="color: white;"></i>
                    </div>
                    <div>
                        Cetak Kartu Pelajar Siswa
                        <div class="page-title-subheading">
                            Cetak Kartu Identitas Siswa standar PVC CR-80 atau lembar A4 siap potong dilengkapi QR Code NIS.
                        </div>
                    </div>
                </div>
                <div class="page-title-actions">
                    <a href="{{ route('siswa.index') }}" class="btn btn-outline-secondary shadow-sm font-weight-semibold" style="border-radius: 8px;">
                        <i class="fa fa-arrow-left mr-1"></i> Kembali ke Data Siswa
                    </a>
                </div>
            </div>
        </div>

        <!-- FILTER WORKSPACE -->
        <div class="kp-ui-card">
            <form method="GET" action="{{ route('siswa.kartu-pelajar.index') }}">
                <div class="row">
                    <div class="col-sm-6 col-md-4 col-lg-2 mb-2">
                        <label class="font-weight-bold small">Tahun Ajaran</label>
                        <select name="tahun_ajaran_id" class="form-control form-control-sm">
                            @foreach ($tahunAjaranOptions as $ta)
                                <option value="{{ $ta->sqid }}" @selected((string) $filters['tahun_ajaran_id'] === (string) $ta->id)>
                                    {{ $ta->nama_tahun_ajaran }} - Sem {{ $ta->semester }}{{ $ta->is_active ? ' (Aktif)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-4 col-lg-2 mb-2">
                        <label class="font-weight-bold small">Kelas</label>
                        <select name="kelas_id" class="form-control form-control-sm">
                            <option value="">-- Pilih Kelas --</option>
                            @foreach ($kelasOptions as $k)
                                <option value="{{ $k->sqid }}" @selected((string) $filters['kelas_id'] === (string) $k->id)>
                                    {{ $k->nama_kelas }} ({{ $k->jenjang_kelas }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-4 col-lg-2 mb-2">
                        <label class="font-weight-bold small">Angkatan</label>
                        <select name="angkatan_id" class="form-control form-control-sm">
                            <option value="">Semua Angkatan</option>
                            @foreach ($angkatanFilterOptions as $ang)
                                <option value="{{ $ang->sqid }}" @selected((string) $filters['angkatan_id'] === (string) $ang->id)>
                                    {{ $ang->display_label }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-4 col-lg-2 mb-2">
                        <label class="font-weight-bold small">Jenjang</label>
                        <select name="jenjang" class="form-control form-control-sm">
                            <option value="">Semua Jenjang</option>
                            @foreach ($jenjangOptions as $j)
                                <option value="{{ $j }}" @selected($filters['jenjang'] === $j)>{{ $j }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-4 col-lg-2 mb-2">
                        <label class="font-weight-bold small">Status</label>
                        <select name="status" class="form-control form-control-sm">
                            <option value="Aktif" @selected($filters['status'] === 'Aktif')>Aktif</option>
                            <option value="all" @selected($filters['status'] === 'all')>Semua</option>
                            <option value="Lulus" @selected($filters['status'] === 'Lulus')>Lulus</option>
                            <option value="Pindah" @selected($filters['status'] === 'Pindah')>Pindah</option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-4 col-lg-2 mb-2">
                        <label class="font-weight-bold small">Cari Nama / NIS</label>
                        <input type="text" name="search" value="{{ $filters['search'] }}" class="form-control form-control-sm"
                            placeholder="Nama atau NIS...">
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center justify-content-between mt-2 pt-2 border-top gap-2">
                    <span class="small text-muted">
                        <i class="fa fa-qrcode mr-1 text-warning"></i> QR Code pada kartu memuat <strong>NIS siswa</strong> (offline scan-ready).
                    </span>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('siswa.kartu-pelajar.index', ['show_all' => 1, 'status' => 'Aktif']) }}"
                            class="btn btn-sm btn-outline-secondary font-weight-semibold">
                            <i class="fa fa-users mr-1"></i> Tampilkan Semua Aktif
                        </a>
                        <button type="submit" class="btn btn-sm text-white font-weight-bold"
                            style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%);">
                            <i class="fa fa-filter mr-1"></i> Tampilkan Siswa
                        </button>
                    </div>
                </div>
            </form>
        </div>

        @if (! $hasExplicitFilter)
            <div class="kp-ui-card text-center py-5">
                <i class="fa fa-id-card text-warning mb-2" style="font-size: 2.4rem; opacity: 0.75;"></i>
                <h5 class="font-weight-bold mb-1">Pilih Kelas atau Filter Siswa Terlebih Dahulu</h5>
                <p class="small text-muted mb-0">
                    Anda dapat memilih 1 kelas tertentu, mencari NIS/Nama siswa, atau klik <strong>Tampilkan Semua Aktif</strong> untuk mencetak Kartu Pelajar secara massal.
                </p>
            </div>
        @elseif ($students->isEmpty())
            <div class="kp-ui-card text-center py-5">
                <i class="fa fa-search text-muted mb-2" style="font-size: 2rem; opacity: 0.6;"></i>
                <h5 class="font-weight-bold mb-1">Tidak Ada Siswa Sesuai Filter</h5>
                <p class="small text-muted mb-0">Silakan sesuaikan filter kelas, jenjang, status, atau kata kunci pencarian.</p>
            </div>
        @else
            <!-- PRATINJAU KARTU SAMPEL -->
            @if ($previewCard !== null)
                <div class="kp-ui-card">
                    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
                        <div>
                            <div class="font-weight-bold text-slate-800">
                                <i class="fa fa-eye text-warning mr-1"></i> Pratinjau Desain Kartu ({{ $previewCard['siswa']->nama_lengkap }})
                            </div>
                            <div class="small text-muted">Warna tema otomatis mengikuti jenjang unit sekolah ({{ $previewCard['jenjang'] }}).</div>
                        </div>
                        <span class="badge badge-info">{{ $students->count() }} Siswa Siap Dicetak</span>
                    </div>

                    <div class="kp-preview-grid">
                        <div class="kp-preview-stage">
                            <div class="small font-weight-bold text-muted mb-2">Tampak Depan</div>
                            @include('pdf.siswa._kartu_item', ['card' => $previewCard, 'face' => 'front', 'isWebPreview' => true])
                        </div>
                        <div class="kp-preview-stage">
                            <div class="small font-weight-bold text-muted mb-2">Tampak Belakang</div>
                            @include('pdf.siswa._kartu_item', ['card' => $previewCard, 'face' => 'back', 'isWebPreview' => true])
                        </div>
                    </div>
                </div>
            @endif

            <!-- FORM CETAK MASSAL -->
            <form method="POST" action="{{ route('siswa.kartu-pelajar.pdf') }}" target="_blank" id="kpBatchForm">
                @csrf
                @if ($selectedKelas !== null)
                    <input type="hidden" name="kelas_id" value="{{ $selectedKelas->sqid }}">
                @endif

                <div class="kp-ui-card">
                    <div class="row align-items-end mb-3">
                        <div class="col-md-4 mb-2">
                            <label class="font-weight-bold small">Ukuran Kertas / Printer</label>
                            <select name="format" id="kpFormatSelect" class="form-control form-control-sm no-select2" data-no-select2="true">
                                @foreach ($formatOptions as $val => $label)
                                    <option value="{{ $val }}" @selected($filters['format'] === $val)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5 mb-2">
                            <label class="font-weight-bold small">Mode Sisi Cetak (Depan / Belakang)</label>
                            <select name="side" id="kpSideSelect" class="form-control form-control-sm no-select2" data-no-select2="true">
                                @foreach ($sideOptions as $val => $label)
                                    <option value="{{ $val }}" @selected($filters['side'] === $val)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 mb-2 text-right">
                            <button type="submit" class="btn btn-danger btn-sm font-weight-bold w-100 shadow-sm" style="height: 36px;">
                                <i class="fa fa-file-pdf mr-1"></i> Cetak PDF Terpilih (<span id="kpSelectedCount">{{ $students->count() }}</span>)
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover mb-0" id="kpStudentsTable">
                            <thead>
                                <tr>
                                    <th style="width: 40px;" class="text-center">
                                        <input type="checkbox" id="kpCheckAll" checked aria-label="Pilih semua siswa">
                                    </th>
                                    <th>Siswa</th>
                                    <th>NIS / NISN</th>
                                    <th>Kelas / Unit</th>
                                    <th class="text-center">Foto</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-center">Aksi Cepat</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($students as $student)
                                    <tr>
                                        <td class="text-center">
                                            <input type="checkbox" name="nis[]" value="{{ $student->sqid }}" class="kp-student-cb" checked>
                                        </td>
                                        <td>
                                            <div class="font-weight-bold">{{ $student->nama_lengkap }}</div>
                                            <div class="small text-muted">{{ $student->jenis_kelamin_label }}</div>
                                        </td>
                                        <td class="small">
                                            <div class="font-weight-bold">{{ $student->nis }}</div>
                                            @if ($student->nisn)
                                                <div class="text-muted">NISN: {{ $student->nisn }}</div>
                                            @endif
                                        </td>
                                        <td class="small">
                                            @if ($selectedKelas !== null)
                                                <strong>{{ $selectedKelas->nama_kelas }}</strong> ({{ $selectedKelas->jenjang_kelas }})
                                            @elseif ($student->kelas)
                                                <strong>{{ $student->kelas->nama_kelas }}</strong> ({{ $student->kelas->jenjang_kelas }})
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if ($student->avatar)
                                                <span class="badge badge-success">Ada Foto</span>
                                            @else
                                                <span class="badge badge-warning">Inisial</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span class="badge {{ $student->status_badge_class }}">{{ $student->status }}</span>
                                        </td>
                                        <td class="text-center">
                                            <a href="{{ route('siswa.kartu-pelajar.single', ['siswa' => $student, 'format' => $filters['format'], 'side' => $filters['side']]) }}"
                                                target="_blank" rel="noopener"
                                                class="btn btn-sm btn-outline-primary kp-single-link">
                                                <i class="fa fa-print mr-1"></i> Cetak 1 Siswa
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>
        @endif
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const checkAll = document.getElementById('kpCheckAll');
            const checkboxes = Array.from(document.querySelectorAll('.kp-student-cb'));
            const countEl = document.getElementById('kpSelectedCount');
            const form = document.getElementById('kpBatchForm');
            const formatSel = document.getElementById('kpFormatSelect');
            const sideSel = document.getElementById('kpSideSelect');

            const updateCount = () => {
                const checked = checkboxes.filter((cb) => cb.checked).length;
                if (countEl) {
                    countEl.textContent = checked;
                }
                if (checkAll && checkboxes.length > 0) {
                    checkAll.checked = checked === checkboxes.length;
                }
            };

            if (checkAll) {
                checkAll.addEventListener('change', () => {
                    checkboxes.forEach((cb) => {
                        cb.checked = checkAll.checked;
                    });
                    updateCount();
                });
            }

            checkboxes.forEach((cb) => cb.addEventListener('change', updateCount));

            if (form) {
                form.addEventListener('submit', (e) => {
                    const checked = checkboxes.filter((cb) => cb.checked).length;
                    if (checked === 0) {
                        e.preventDefault();
                        if (window.toastr) {
                            window.toastr.warning('Pilih minimal satu siswa terlebih dahulu.');
                        } else {
                            alert('Pilih minimal satu siswa terlebih dahulu.');
                        }
                    }
                });
            }

            const syncSingleLinks = () => {
                if (!formatSel || !sideSel) {
                    return;
                }
                document.querySelectorAll('.kp-single-link').forEach((link) => {
                    try {
                        const url = new URL(link.href, window.location.origin);
                        url.searchParams.set('format', formatSel.value);
                        url.searchParams.set('side', sideSel.value);
                        link.href = url.toString();
                    } catch (err) {}
                });
            };

            if (formatSel) formatSel.addEventListener('change', syncSingleLinks);
            if (sideSel) sideSel.addEventListener('change', syncSingleLinks);
        });
    </script>
@endsection

