@extends('layouts.appui')

@section('title')
    <title>Leger Nilai &amp; Rekap Rapor - PION Yayasan Prima Insani</title>
@endsection

@push('css')
    <style>
        .lg-filter-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 0.85rem;
            align-items: end;
        }

        @media (min-width: 768px) {
            .lg-filter-grid--wali {
                grid-template-columns: minmax(0, 1.3fr) minmax(260px, auto);
            }

            .lg-filter-grid--admin {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .lg-filter-grid--admin .lg-filter-periode {
                grid-column: 1 / -1;
            }
        }

        @media (min-width: 1120px) {
            .lg-filter-grid--admin {
                grid-template-columns: minmax(0, 1.1fr) minmax(0, 1.35fr) auto;
            }

            .lg-filter-grid--admin .lg-filter-periode {
                grid-column: auto;
            }
        }

        .lg-periode-tabs {
            display: flex;
            align-items: center;
            width: 100%;
            height: 2.5rem;
            min-height: 2.5rem;
            padding: 0.22rem;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 0.625rem;
            gap: 0.22rem;
            box-sizing: border-box;
        }

        .lg-periode-tab {
            flex: 1 1 0;
            height: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            padding: 0 0.85rem;
            border-radius: 0.45rem;
            border: 0;
            background: transparent;
            font-size: 0.8rem;
            font-weight: 600;
            color: #475569;
            cursor: pointer;
            transition: all 0.15s ease;
            white-space: nowrap;
        }

        .lg-periode-tab:hover {
            color: #0f172a;
            background: rgba(255, 255, 255, 0.6);
        }

        .lg-periode-tab.is-active {
            background: #ffffff;
            color: #c2410c;
            font-weight: 700;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1);
        }

        .lg-kpi-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        @media (min-width: 992px) {
            .lg-kpi-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        .lg-kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 0.9rem 1.05rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }

        .lg-kpi-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
        }

        .lg-kpi-label {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }

        .lg-kpi-value {
            font-size: 1.38rem;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.2;
            margin-top: 0.22rem;
            font-variant-numeric: tabular-nums;
        }

        .lg-kpi-icon {
            width: 40px;
            height: 40px;
            border-radius: 11px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            flex-shrink: 0;
        }

        .lg-preview-card {
            background: #ffffff;
            border: 1px solid #e2e8f0 !important;
            border-radius: 16px;
            overflow: hidden;
        }

        .lg-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.95rem 1.25rem;
            background: #ffffff;
            border-bottom: 1px solid #f1f5f9;
        }

        .lg-search-box {
            position: relative;
            min-width: 210px;
        }

        .lg-search-box .fa-search {
            position: absolute;
            left: 0.7rem;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.75rem;
            pointer-events: none;
        }

        .lg-search-input {
            width: 100%;
            padding: 0.38rem 0.75rem 0.38rem 2rem;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            font-size: 0.78rem;
            color: #1e293b;
            background: #f8fafc;
            transition: all 0.15s ease;
        }

        .lg-search-input:focus {
            outline: none;
            background: #ffffff;
            border-color: #f97316;
            box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12);
        }

        .lg-table-wrap {
            overflow-x: auto;
        }

        .lg-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.79rem;
        }

        .lg-table thead th {
            background: #f8fafc;
            color: #475569;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: 0.75rem 0.6rem;
            border-right: 1px solid #e2e8f0;
            border-bottom: 1.5px solid #cbd5e1;
            white-space: nowrap;
            vertical-align: middle;
        }

        .lg-table thead th:last-child,
        .lg-table tbody td:last-child {
            border-right: 0;
        }

        .lg-table tbody td {
            padding: 0.65rem 0.6rem;
            border-right: 1px solid #f1f5f9;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
            background: #ffffff;
            color: #334155;
            font-variant-numeric: tabular-nums;
        }

        .lg-table tbody tr:nth-child(even) td {
            background: #fcfdff;
        }

        .lg-table tbody tr.js-lg-row:hover td {
            background: #fff7ed;
        }

        .lg-sticky-no {
            min-width: 40px;
            width: 40px;
        }

        .lg-sticky-name {
            min-width: 165px;
        }

        .lg-table thead th.lg-sticky-no,
        .lg-table thead th.lg-sticky-name {
            background: #f1f5f9;
            color: #334155;
        }

        @media (min-width: 640px) {
            .lg-sticky-no {
                position: sticky;
                left: 0;
                z-index: 3;
                min-width: 44px;
                width: 44px;
            }

            .lg-sticky-name {
                position: sticky;
                left: 44px;
                z-index: 3;
                min-width: 200px;
                box-shadow: 3px 0 8px -3px rgba(15, 23, 42, 0.08);
            }

            .lg-table thead th.lg-sticky-no,
            .lg-table thead th.lg-sticky-name {
                z-index: 5;
            }
        }

        .lg-col-avg {
            background: #fffaf5 !important;
            color: #c2410c !important;
            font-weight: 700;
        }

        .lg-table thead th.lg-col-avg {
            background: #fff7ed !important;
            color: #c2410c !important;
        }

        .lg-cell-remedial {
            background: #fef2f2 !important;
            color: #b91c1c !important;
            font-weight: 700;
        }

        .lg-summary-row td {
            background: #f1f5f9 !important;
            font-weight: 700;
            color: #0f172a;
            border-top: 1.5px solid #cbd5e1;
            border-bottom: 0;
        }

        .lg-rank-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 28px;
            padding: 0.16rem 0.45rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
        }

        .lg-rank-pill--top {
            background: #fef3c7;
            color: #b45309;
            border: 1px solid #fde68a;
        }

        .lg-rank-pill--default {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
        }

        .lg-btn-excel {
            background: #ecfdf5;
            color: #047857 !important;
            border: 1px solid #a7f3d0;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.15s ease;
        }

        .lg-btn-excel:hover {
            background: #d1fae5;
            border-color: #6ee7b7;
        }

        .lg-btn-pdf {
            background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important;
            color: #ffffff !important;
            border: 0;
            border-radius: 10px;
            font-weight: 600;
        }
    </style>
@endpush

@section('content')
    @php
        $isAdminMode = (bool) ($isAdminMode ?? true);
        $routePrefix = $routePrefix ?? 'penilaian-leger';
        $tahunAjaranOptions = $tahunAjaranOptions ?? collect();
        $kelasOptions = $kelasOptions ?? collect();
        $selectedTahunAjaran = $selectedTahunAjaran ?? null;
        $selectedTahunAjaranId = $selectedTahunAjaranId ?? null;
        $selectedKelas = $selectedKelas ?? null;
        $periodeOptions = $periodeOptions ?? \App\Models\Admin\Penilaian\PeriodeTp::PERIODE_OPTIONS;
        $periode = $periode ?? \App\Models\Admin\Penilaian\PeriodeTp::PERIODE_MID;
        $periodeLabel = $periodeLabel ?? ($periodeOptions[$periode] ?? strtoupper((string) $periode));
        $isSd = (bool) ($isSd ?? false);
        $isSemesterDua = (bool) ($isSemesterDua ?? false);
        $showKeputusan = (bool) ($showKeputusan ?? false);
        $mapels = $mapels ?? collect();
        $rows = $rows ?? [];
        $mapelAverages = $mapelAverages ?? [];
        $summaryStats = $summaryStats ?? ['total_siswa' => 0, 'total_mapel' => 0, 'class_average' => null, 'highest_average' => null];
        $peranDiKelas = $peranDiKelas ?? null;

        $selectedKelasUnitLabel = $selectedKelas
            ? ($selectedKelas->relationLoaded('sekolah') && $selectedKelas->sekolah
                ? trim((string) ($selectedKelas->sekolah->kode_unit ?: $selectedKelas->jenjang_kelas))
                : strtoupper(trim((string) $selectedKelas->jenjang_kelas)))
            : '';
        $selectedWaliNama = $selectedKelas
            ? ($selectedKelas->relationLoaded('waliKelas') && $selectedKelas->waliKelas
                ? $selectedKelas->waliKelas->nama_gelar
                : ($selectedKelas->karyawan_nipy ?: '-'))
            : '-';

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

    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="pe-7s-display1" style="color: white;"></i>
                    </div>
                    <div>
                        Leger Nilai &amp; Rekap Rapor
                        @if ($peranDiKelas)
                            <span class="badge badge-warning text-dark ml-1 align-middle" style="font-size: 0.7rem;">{{ $peranDiKelas }}</span>
                        @endif
                        <div class="page-title-subheading">
                            Pratinjau matriks nilai, peringkat kelas, T2Q, ekstrakurikuler, ketidakhadiran, serta export resmi Excel &amp; PDF Landscape.
                        </div>
                    </div>
                </div>

                @if ($selectedKelas)
                    <div class="page-title-actions d-flex flex-wrap gap-2">
                        <a href="{{ route($routePrefix.'.export-excel', ['kelas' => $selectedKelas, 'periode' => $periode]) }}"
                            class="btn shadow-sm lg-btn-excel">
                            <i class="fa fa-file-excel mr-1"></i> Export Excel (.xlsx)
                        </a>
                        <a href="{{ route($routePrefix.'.export-pdf', ['kelas' => $selectedKelas, 'periode' => $periode]) }}"
                            target="_blank" rel="noopener"
                            class="btn shadow-sm lg-btn-pdf">
                            <i class="fa fa-file-pdf mr-1"></i> Export PDF Landscape
                        </a>
                    </div>
                @endif
            </div>
        </div>

        <!-- FILTER KONTEKS -->
        <div class="filter-card">
            <div class="filter-card-header">
                <div class="filter-card-title">
                    <span class="filter-card-icon"><i class="fa fa-sliders-h"></i></span>
                    <span>Filter Leger Kelas</span>
                    @if ($selectedKelasUnitLabel !== '')
                        <span class="badge {{ $isSd ? 'badge-primary' : 'badge-info' }}">{{ $selectedKelasUnitLabel }}</span>
                    @endif
                    <span class="badge" style="background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa;">
                        {{ $periodeLabel }}
                    </span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    @if ($selectedTahunAjaran)
                        <span class="filter-count-pill">
                            <i class="fa fa-calendar-alt text-primary"></i>
                            {{ $selectedTahunAjaran->full_label }}
                        </span>
                    @endif
                </div>
            </div>
            <div class="filter-card-body">
                <form method="GET" action="{{ route($routePrefix.'.index') }}" id="legerFilterForm"
                    class="lg-filter-grid {{ $isAdminMode ? 'lg-filter-grid--admin' : 'lg-filter-grid--wali' }}">
                    <input type="hidden" name="periode" id="lg_periode" value="{{ $periode }}">

                    @if ($isAdminMode)
                        <div>
                            <label for="lg_ta" class="filter-label">Tahun Ajaran / Semester</label>
                            <select name="tahun_ajaran_id" id="lg_ta" class="filter-control"
                                onchange="var k=document.getElementById('lg_kelas'); if(k){k.disabled=true;} this.form.submit()">
                                @forelse ($tahunAjaranOptions as $ta)
                                    <option value="{{ $ta->sqid }}" @selected((int) $selectedTahunAjaranId === (int) $ta->id)>
                                        {{ $ta->full_label }}{{ $ta->is_active ? ' (Aktif)' : '' }}
                                    </option>
                                @empty
                                    <option value="">Belum ada tahun ajaran</option>
                                @endforelse
                            </select>
                        </div>
                    @endif

                    <div>
                        <label for="lg_kelas" class="filter-label">Kelas / Rombel</label>
                        <select name="kelas_id" id="lg_kelas" class="filter-control" onchange="this.form.submit()">
                            @forelse ($kelasOptions as $kls)
                                @php
                                    $klsUnitTag = $kls->relationLoaded('sekolah') && $kls->sekolah
                                        ? trim((string) ($kls->sekolah->kode_unit ?: $kls->jenjang_kelas))
                                        : strtoupper(trim((string) $kls->jenjang_kelas));
                                @endphp
                                <option value="{{ $kls->sqid }}" @selected($selectedKelas && (int) $selectedKelas->id === (int) $kls->id)>
                                    [{{ $klsUnitTag }}] {{ $kls->nama_kelas }}@if (! empty($kls->tingkatan_kelas)) (Tingkat {{ $kls->tingkatan_kelas }})@endif
                                </option>
                            @empty
                                <option value="">Belum ada kelas tersedia</option>
                            @endforelse
                        </select>
                    </div>

                    <div class="lg-filter-periode">
                        <span class="filter-label">Periode Rapor</span>
                        <div class="lg-periode-tabs" role="tablist" aria-label="Pilih periode leger">
                            @foreach ($periodeOptions as $key => $label)
                                <button type="button"
                                    class="lg-periode-tab {{ $periode === $key ? 'is-active' : '' }}"
                                    onclick="document.getElementById('lg_periode').value='{{ $key }}'; document.getElementById('legerFilterForm').submit();">
                                    <i class="fa {{ $key === \App\Models\Admin\Penilaian\PeriodeTp::PERIODE_MID ? 'fa-clock' : 'fa-flag-checkered' }}"></i>
                                    <span>{{ $label }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </form>
            </div>
        </div>

        @if (! $selectedKelas)
            <div class="main-card card border-0 shadow-sm" style="border-radius: 16px; border: 1px solid #e2e8f0 !important;">
                <div class="card-body text-center py-5">
                    <div class="d-inline-flex align-items-center justify-content-center mb-3"
                        style="width: 48px; height: 48px; border-radius: 14px; background: #fff7ed; color: #ea580c; font-size: 1.15rem;">
                        <i class="fa fa-table"></i>
                    </div>
                    <h5 class="font-weight-bold text-dark mb-1">Belum Ada Kelas Tersedia</h5>
                    <p class="small text-muted mb-0">
                        Pilih Tahun Ajaran lain atau pastikan rombongan belajar sudah didaftarkan pada tahun ajaran terkait.
                    </p>
                </div>
            </div>
        @else
            <!-- KPI RINGKASAN -->
            <div class="lg-kpi-grid">
                <div class="lg-kpi-card">
                    <div>
                        <div class="lg-kpi-label">Total Siswa</div>
                        <div class="lg-kpi-value">{{ $summaryStats['total_siswa'] ?? 0 }}</div>
                    </div>
                    <span class="lg-kpi-icon" style="background: #eff6ff; color: #2563eb;"><i class="fa fa-users"></i></span>
                </div>
                <div class="lg-kpi-card">
                    <div>
                        <div class="lg-kpi-label">{{ $isSd ? 'Rata-Rata Kelas' : 'Mata Pelajaran' }}</div>
                        <div class="lg-kpi-value" style="color: #ea580c;">
                            @if ($isSd)
                                {{ ($summaryStats['class_average'] ?? null) !== null ? number_format((float) $summaryStats['class_average'], 2) : '-' }}
                            @else
                                Non-Mapel
                            @endif
                        </div>
                    </div>
                    <span class="lg-kpi-icon" style="background: #fff7ed; color: #ea580c;"><i class="fa fa-chart-line"></i></span>
                </div>
                <div class="lg-kpi-card">
                    <div>
                        <div class="lg-kpi-label">{{ $isSd ? 'Rata Tertinggi' : 'Periode Rapor' }}</div>
                        <div class="lg-kpi-value" style="color: #047857; {{ $isSd ? '' : 'font-size: 1.05rem;' }}">
                            @if ($isSd)
                                {{ ($summaryStats['highest_average'] ?? null) !== null ? number_format((float) $summaryStats['highest_average'], 2) : '-' }}
                            @else
                                {{ $periodeLabel }}
                            @endif
                        </div>
                    </div>
                    <span class="lg-kpi-icon" style="background: #ecfdf5; color: #059669;"><i class="fa fa-award"></i></span>
                </div>
                <div class="lg-kpi-card">
                    <div>
                        <div class="lg-kpi-label">{{ $showKeputusan ? 'Keputusan Ditetapkan' : 'Total Mapel' }}</div>
                        <div class="lg-kpi-value" style="color: #6d28d9;">
                            @if ($showKeputusan)
                                {{ $decidedCount }}/{{ $summaryStats['total_siswa'] ?? 0 }}
                            @else
                                {{ $isSd ? ($summaryStats['total_mapel'] ?? 0) : '-' }}
                            @endif
                        </div>
                    </div>
                    <span class="lg-kpi-icon" style="background: #f5f3ff; color: #7c3aed;"><i class="fa fa-clipboard-check"></i></span>
                </div>
            </div>

            <!-- TABEL PREVIEW LEGER -->
            <div class="lg-preview-card shadow-sm">
                <div class="lg-toolbar">
                    <div class="d-flex align-items-center gap-3">
                        <span class="d-inline-flex align-items-center justify-content-center flex-shrink-0"
                            style="width: 36px; height: 36px; border-radius: 10px; background: #fff7ed; color: #ea580c;">
                            <i class="fa fa-layer-group"></i>
                        </span>
                        <div>
                            <h6 class="mb-0 font-weight-bold text-dark">
                                Leger Kelas {{ $selectedKelas->nama_kelas }} &bull; {{ $periodeLabel }}
                            </h6>
                            <small class="text-muted">Wali Kelas: <strong class="text-dark">{{ $selectedWaliNama }}</strong></small>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        @if ($rows !== [])
                            <div class="lg-search-box">
                                <i class="fa fa-search"></i>
                                <input type="text" id="lgStudentSearch" class="lg-search-input"
                                    placeholder="Cari nama / NIS siswa...">
                            </div>
                        @endif
                        @if ($showKeputusan)
                            <a href="{{ route($isAdminMode ? 'penilaian-kenaikan-kelas.index' : 'wali-kelas.kenaikan-kelas.index', \App\Support\Sqid::encodeQueryParams(array_filter(['tahun_ajaran_id' => $isAdminMode ? $selectedTahunAjaranId : null, 'kelas_id' => $selectedKelas->id]))) }}"
                                class="btn btn-sm font-weight-semibold"
                                style="background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; border-radius: 9px;">
                                <i class="fa fa-graduation-cap mr-1"></i> Keputusan Kenaikan
                            </a>
                        @endif
                        @if ($isAdminMode)
                            <a href="{{ route('penilaian-rapor.index', \App\Support\Sqid::encodeQueryParams(array_filter(['tahun_ajaran_id' => $selectedTahunAjaranId, 'kelas_id' => $selectedKelas->id, 'periode' => $periode]))) }}"
                                class="btn btn-sm font-weight-semibold"
                                style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; border-radius: 9px;">
                                <i class="fa fa-print mr-1"></i> Rapor Individual
                            </a>
                        @endif
                    </div>
                </div>

                <div class="lg-table-wrap">
                    <table class="lg-table mb-0">
                        <thead>
                            <tr>
                                <th class="text-center lg-sticky-no">No</th>
                                <th class="text-center">NIS</th>
                                <th class="lg-sticky-name">Nama Siswa</th>
                                <th class="text-center">L/P</th>
                                @if ($isSd)
                                    @foreach ($mapels as $mp)
                                        <th class="text-center" title="{{ $mp->nama_mata_pelajaran }}">
                                            {{ strtoupper(trim((string) ($mp->singkatan ?: \Illuminate\Support\Str::limit($mp->nama_mata_pelajaran, 8, '')))) }}
                                        </th>
                                    @endforeach
                                    <th class="text-center">Jumlah</th>
                                    <th class="text-center lg-col-avg">Rata-Rata</th>
                                    <th class="text-center">Rank</th>
                                    <th class="text-center">Tuntas KKM</th>
                                @endif
                                <th>T2Q</th>
                                <th>Ekstrakurikuler</th>
                                <th class="text-center" title="Sakit">S</th>
                                <th class="text-center" title="Izin">I</th>
                                <th class="text-center" title="Alpa / Tanpa Keterangan">A</th>
                                @if ($showKeputusan)
                                    <th>Keputusan Akhir</th>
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
                                    $studentNis = $siswa?->nis ?? $anggota->siswa_nis ?? '-';
                                    $studentName = $siswa?->nama_lengkap ?? $anggota->siswa_nis ?? '-';
                                    $sakitVal = (int) ($presensi['sakit'] ?? 0);
                                    $izinVal = (int) ($presensi['izin'] ?? 0);
                                    $alpaVal = (int) ($presensi['alpa'] ?? 0);
                                @endphp
                                <tr class="js-lg-row" data-search="{{ strtolower($studentName.' '.$studentNis) }}">
                                    <td class="text-center text-muted font-weight-semibold lg-sticky-no">{{ $idx + 1 }}</td>
                                    <td class="text-center text-nowrap text-muted">{{ $studentNis }}</td>
                                    <td class="font-weight-bold text-dark lg-sticky-name">
                                        {{ $studentName }}
                                    </td>
                                    <td class="text-center text-muted">{{ $siswa?->jenis_kelamin ?: '-' }}</td>

                                    @if ($isSd)
                                        @foreach ($mapels as $mp)
                                            @php
                                                $cell = $row['scores_by_mapel'][$mp->id] ?? ['nilai' => null, 'tuntas' => null];
                                                $nilai = $cell['nilai'] ?? null;
                                                $isRemedial = $nilai !== null && ($cell['tuntas'] ?? null) === false;
                                            @endphp
                                            <td class="text-center {{ $isRemedial ? 'lg-cell-remedial' : '' }}">
                                                {{ $nilai !== null ? number_format((float) $nilai, 1) : '-' }}
                                            </td>
                                        @endforeach
                                        <td class="text-center font-weight-bold text-dark">
                                            {{ $row['jumlah_nilai'] !== null ? number_format((float) $row['jumlah_nilai'], 1) : '-' }}
                                        </td>
                                        <td class="text-center lg-col-avg">
                                            {{ $row['rata_rapor'] !== null ? number_format((float) $row['rata_rapor'], 2) : '-' }}
                                        </td>
                                        <td class="text-center">
                                            @if ($row['rank'] !== null)
                                                <span class="lg-rank-pill {{ (int) $row['rank'] <= 3 ? 'lg-rank-pill--top' : 'lg-rank-pill--default' }}">
                                                    #{{ $row['rank'] }}
                                                </span>
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if (($row['scored_count'] ?? 0) > 0)
                                                <span class="badge {{ (int) ($row['belum_tuntas_count'] ?? 0) === 0 ? 'badge-success' : 'badge-warning text-dark' }} px-2 py-1">
                                                    {{ $row['tuntas_count'] }}/{{ $row['scored_count'] }}
                                                </span>
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                    @endif

                                    <td style="min-width: 135px;">{{ $row['t2q_summary'] ?? '-' }}</td>
                                    <td style="min-width: 155px;">{{ $row['ekskul_summary'] ?? '-' }}</td>
                                    <td class="text-center {{ $sakitVal > 0 ? 'font-weight-bold text-warning' : 'text-muted' }}">{{ $sakitVal }}</td>
                                    <td class="text-center {{ $izinVal > 0 ? 'font-weight-bold text-info' : 'text-muted' }}">{{ $izinVal }}</td>
                                    <td class="text-center {{ $alpaVal > 0 ? 'font-weight-bold text-danger' : 'text-muted' }}">{{ $alpaVal }}</td>

                                    @if ($showKeputusan)
                                        <td style="min-width: 165px;">
                                            @if ($keputusan instanceof \App\Models\Admin\Penilaian\KeputusanKenaikanKelas)
                                                <span class="badge {{ $keputusan->statusBadgeClass() }} px-2 py-1">
                                                    {{ $keputusan->formatDecisionStatement() }}
                                                </span>
                                            @else
                                                <span class="text-muted font-italic">Belum ditentukan</span>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ 9 + ($isSd ? $mapels->count() + 4 : 0) + ($showKeputusan ? 1 : 0) }}"
                                        class="text-center py-4 text-muted">
                                        Belum ada peserta didik terdaftar pada kelas {{ $selectedKelas->nama_kelas }}.
                                    </td>
                                </tr>
                            @endforelse

                            @if ($rows !== [])
                                <tr class="lg-summary-row">
                                    <td class="lg-sticky-no"></td>
                                    <td></td>
                                    <td class="lg-sticky-name">Rata-Rata / Total Kelas</td>
                                    <td class="text-center">-</td>
                                    @if ($isSd)
                                        @foreach ($mapels as $mp)
                                            @php($avgMp = $mapelAverages[$mp->id] ?? null)
                                            <td class="text-center">{{ $avgMp !== null ? number_format((float) $avgMp, 1) : '-' }}</td>
                                        @endforeach
                                        <td class="text-center">-</td>
                                        <td class="text-center" style="color: #c2410c;">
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
                                        <td class="text-center">{{ $decidedCount }}/{{ count($rows) }} Ditetapkan</td>
                                    @endif
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>

    @push('js')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const searchInput = document.getElementById('lgStudentSearch');
                if (!searchInput) return;

                const rows = Array.from(document.querySelectorAll('tr.js-lg-row'));
                searchInput.addEventListener('input', function () {
                    const query = (this.value || '').trim().toLowerCase();
                    rows.forEach(function (row) {
                        const haystack = row.getAttribute('data-search') || '';
                        row.style.display = query === '' || haystack.includes(query) ? '' : 'none';
                    });
                });
            });
        </script>
    @endpush
@endsection
