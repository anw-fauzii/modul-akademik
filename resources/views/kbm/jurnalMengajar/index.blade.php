@extends('layouts.appui')

@section('title')
    <title>Jurnal Mengajar KBM (SD) - PION</title>
@endsection

@pushOnce('css')
    <style>
        .jm-wrap {
            margin: 0 auto;
        }

        .jm-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.85rem 1rem;
            margin-bottom: 1.1rem;
        }

        .jm-title-wrap {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            min-width: 0;
        }

        .jm-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: linear-gradient(135deg, #ea580c 0%, #d97706 100%);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
            box-shadow: 0 6px 14px -6px rgba(234, 88, 12, 0.5);
        }

        .jm-title {
            margin: 0;
            font-size: 1.2rem;
            font-weight: 800;
            color: #0f172a;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
            letter-spacing: -0.01em;
        }

        .jm-pill {
            font-size: 0.68rem;
            font-weight: 700;
            padding: 0.18rem 0.58rem;
            border-radius: 999px;
            background: #fff7ed;
            border: 1px solid #fed7aa;
            color: #c2410c;
        }

        .jm-sub {
            font-size: 0.78rem;
            color: #64748b;
            margin-top: 0.18rem;
        }

        .jm-header-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        .jm-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            padding: 0.45rem 0.85rem;
            border-radius: 9px;
            font-size: 0.78rem;
            font-weight: 700;
            text-decoration: none !important;
            border: 1px solid transparent;
            cursor: pointer;
            transition: all 0.15s ease;
            line-height: 1.2;
            white-space: nowrap;
        }

        .jm-btn-sm {
            padding: 0.32rem 0.65rem;
            border-radius: 7px;
            font-size: 0.72rem;
        }

        .jm-btn-primary {
            background: linear-gradient(135deg, #ea580c 0%, #d97706 100%);
            color: #ffffff !important;
            box-shadow: 0 4px 12px -4px rgba(234, 88, 12, 0.45);
        }

        .jm-btn-primary:hover {
            filter: brightness(1.05);
        }

        .jm-btn-inval {
            background: #d97706;
            color: #ffffff !important;
        }

        .jm-btn-inval:hover {
            background: #b45309;
        }

        .jm-btn-light {
            background: #ffffff;
            color: #334155 !important;
            border-color: #cbd5e1;
        }

        .jm-btn-light:hover {
            background: #f8fafc;
            border-color: #94a3b8;
        }

        .jm-btn-warn {
            background: #fffbeb;
            color: #b45309 !important;
            border-color: #fde68a;
        }

        .jm-btn-warn:hover {
            background: #fef3c7;
            border-color: #f59e0b;
        }

        .jm-btn-danger {
            background: #fef2f2;
            color: #dc2626 !important;
            border-color: #fecaca;
        }

        .jm-btn-danger:hover {
            background: #fee2e2;
            border-color: #f87171;
        }

        .jm-kpi-grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 0.8rem;
            margin-bottom: 1rem;
        }

        @media (min-width: 640px) {
            .jm-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 1024px) {
            .jm-kpi-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        .jm-kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 13px;
            padding: 0.9rem 1.05rem;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
        }

        .jm-kpi-label {
            font-size: 0.69rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }

        .jm-kpi-val {
            margin-top: 0.25rem;
            font-size: 1.4rem;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.2;
        }

        .jm-kpi-foot {
            margin-top: 0.25rem;
            font-size: 0.72rem;
            color: #64748b;
        }

        .jm-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 2px 10px -4px rgba(15, 23, 42, 0.05);
            margin-bottom: 1rem;
            overflow: hidden;
        }

        .jm-card-head {
            padding: 0.9rem 1.15rem;
            border-bottom: 1px solid #f1f5f9;
            background: #fafbfc;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.65rem;
        }

        .jm-card-title {
            margin: 0;
            font-size: 0.94rem;
            font-weight: 800;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 0.45rem;
        }

        .jm-card-sub {
            font-size: 0.74rem;
            color: #64748b;
            margin-top: 0.12rem;
        }

        .jm-filter-form {
            padding: 0.95rem 1.15rem;
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 0.7rem;
            align-items: end;
        }

        @media (min-width: 640px) {
            .jm-filter-form {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 1024px) {
            .jm-filter-form {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            }
        }

        .jm-filter-field {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .jm-filter-label {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #64748b;
            margin: 0;
        }

        .jm-filter-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.45rem;
        }

        .jm-check-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.36rem 0.68rem;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            font-size: 0.75rem;
            font-weight: 600;
            color: #334155;
            cursor: pointer;
            margin: 0;
            white-space: nowrap;
        }

        .jm-check-pill input {
            accent-color: #ea580c;
            width: 14px;
            height: 14px;
            margin: 0;
            cursor: pointer;
        }

        .jm-agenda-grid {
            padding: 0.95rem 1.15rem;
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 0.75rem;
        }

        @media (min-width: 768px) {
            .jm-agenda-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 1200px) {
            .jm-agenda-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        .jm-agenda-item {
            border: 1px solid #e2e8f0;
            border-left: 4px solid #ea580c;
            border-radius: 12px;
            padding: 0.8rem 0.95rem;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 0.55rem;
            transition: box-shadow 0.15s ease, border-color 0.15s ease;
        }

        .jm-agenda-item:hover {
            box-shadow: 0 4px 12px -6px rgba(15, 23, 42, 0.12);
        }

        .jm-agenda-item.is-filled {
            border-left-color: #10b981;
            background: #f8fffc;
        }

        .jm-agenda-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.45rem;
            margin-bottom: 0.35rem;
        }

        .jm-agenda-foot {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.45rem;
            padding-top: 0.5rem;
            border-top: 1px dashed #e2e8f0;
        }

        .jm-feed {
            padding: 0.95rem 1.15rem;
            display: flex;
            flex-direction: column;
            gap: 0.8rem;
        }

        .jm-entry-card {
            border: 1px solid #e2e8f0;
            border-left: 4px solid #0284c7;
            border-radius: 12px;
            padding: 0.95rem 1.05rem;
            background: #ffffff;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .jm-entry-card.is-inval {
            border-left-color: #d97706;
        }

        .jm-entry-card.is-delay {
            border-left-color: #dc2626;
        }

        .jm-entry-card:hover {
            box-shadow: 0 4px 14px -6px rgba(15, 23, 42, 0.1);
        }

        .jm-entry-head {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.65rem;
            margin-bottom: 0.55rem;
        }

        .jm-meta-badges {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem;
        }

        .jm-badge-soft {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.2rem 0.52rem;
            border-radius: 999px;
            font-size: 0.68rem;
            font-weight: 700;
            line-height: 1.1;
        }

        .jm-badge-neutral {
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
        }

        .jm-badge-delay {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .jm-badge-ontime {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }

        .jm-badge-tp {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        .jm-delay-box {
            font-size: 0.78rem;
            padding: 0.45rem 0.7rem;
            border-radius: 8px;
            background: #fef2f2;
            color: #991b1b;
            border-left: 3px solid #ef4444;
            margin-bottom: 0.55rem;
        }

        .jm-entry-materi {
            font-size: 0.84rem;
            color: #1e293b;
            line-height: 1.5;
        }

        .jm-entry-notes {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem 1.2rem;
            margin-top: 0.4rem;
            font-size: 0.76rem;
            color: #64748b;
        }

        .jm-entry-footer-tags {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem;
            margin-top: 0.6rem;
            padding-top: 0.55rem;
            border-top: 1px dashed #e2e8f0;
        }

        .jm-switcher {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.4rem;
            margin-bottom: 0.9rem;
        }

        .jm-class-chip {
            display: inline-flex;
            align-items: center;
            padding: 0.36rem 0.78rem;
            border-radius: 9px;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            color: #475569;
            font-size: 0.76rem;
            font-weight: 700;
            text-decoration: none !important;
        }

        .jm-class-chip.is-active {
            background: #ea580c;
            border-color: #ea580c;
            color: #ffffff;
        }

        .jm-toolbar-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .jm-tabs {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem;
            padding: 0.32rem;
            background: #e2e8f0;
            border-radius: 11px;
        }

        .jm-tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.45rem 0.95rem;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 700;
            color: #475569;
            text-decoration: none !important;
            transition: all 0.15s ease;
        }

        .jm-tab-btn:hover {
            color: #0f172a;
            background: rgba(255, 255, 255, 0.55);
        }

        .jm-tab-btn.is-active {
            background: #ffffff;
            color: #ea580c;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
        }

        .jm-btn-excel {
            background: #059669;
            color: #ffffff !important;
        }

        .jm-btn-excel:hover {
            background: #047857;
        }

        .jm-btn-pdf {
            background: #dc2626;
            color: #ffffff !important;
        }

        .jm-btn-pdf:hover {
            background: #b91c1c;
        }

        .jm-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8rem;
        }

        .jm-table th,
        .jm-table td {
            padding: 0.62rem 0.78rem;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: top;
            text-align: left;
        }

        .jm-table thead th {
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.69rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            white-space: nowrap;
        }

        .jm-table tbody tr:hover {
            background: #fffcf9;
        }

        .jm-progress-wrap {
            min-width: 130px;
        }

        .jm-progress-track {
            width: 100%;
            height: 7px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 0.25rem;
        }

        .jm-progress-fill {
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, #10b981 0%, #059669 100%);
        }

        .jm-tp-chip-ok {
            display: inline-flex;
            padding: 0.14rem 0.44rem;
            border-radius: 6px;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #047857;
            font-size: 0.67rem;
            font-weight: 700;
        }

        .jm-tp-chip-pending {
            display: inline-flex;
            padding: 0.14rem 0.44rem;
            border-radius: 6px;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            color: #64748b;
            font-size: 0.67rem;
            font-weight: 600;
        }
    </style>
@endPushOnce

@section('content')
    @php
        $portalMode = $portalMode ?? \App\Services\Kbm\JurnalMengajarService::PORTAL_ADMIN;
        $routePrefix = $routePrefix ?? 'jurnal-mengajar';
        $isAdminPortal = $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_ADMIN;
        $isWaliPortal = $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_WALI_KELAS;
        $isGuruMapelPortal = $portalMode === \App\Services\Kbm\JurnalMengajarService::PORTAL_GURU_MAPEL;
        $activeTab = $activeTab ?? \App\Services\Kbm\JurnalMengajarService::TAB_AKTIVITAS;
        $isRekapTab = $activeTab === \App\Services\Kbm\JurnalMengajarService::TAB_REKAP;
        $periodeMode = $periodeMode ?? \App\Services\Kbm\JurnalMengajarService::PERIODE_SEMESTER;
        $periodLabel = $periodLabel ?? ($selectedTahunAjaran?->full_label ?? '1 Semester Penuh');
        $monthOptions = $monthOptions ?? [];
        $agendaBlocks = $agendaBlocks ?? collect();
        $jurnalList = $jurnalList ?? collect();
        $summary = $summary ?? [];
        $rekapSemester = $rekapSemester ?? ['teacherRows' => collect(), 'mapelTpRows' => collect(), 'studentEventRows' => collect(), 'totals' => []];
        $filters = $filters ?? [];
        $selectedDateString = $selectedDateString ?? now()->toDateString();
        $selectedDateLabel = $selectedDate->copy()->locale('id')->translatedFormat('l, d M Y');

        $baseFilterParams = array_filter([
            'tahun_ajaran_id' => $isAdminPortal ? ($filters['tahun_ajaran_id'] ?? '') : null,
            'kelas_id' => $filters['kelas_id'] ?? '',
            'periode_mode' => $periodeMode,
            'tanggal' => $periodeMode === \App\Services\Kbm\JurnalMengajarService::PERIODE_HARIAN ? $selectedDateString : null,
            'bulan' => $periodeMode === \App\Services\Kbm\JurnalMengajarService::PERIODE_BULANAN ? ($filters['bulan'] ?? '') : null,
            'status_kbm' => $filters['status_kbm'] ?? '',
            'pengajar_nipy' => $filters['pengajar_nipy'] ?? '',
            'hanya_terlambat' => $filters['hanya_terlambat'] ?? '',
            'search' => $filters['search'] ?? '',
        ], static fn (mixed $v): bool => $v !== null && $v !== '');

        $tabAktivitasQuery = \App\Support\Sqid::encodeQueryParams([...$baseFilterParams, 'tab' => 'aktivitas']);
        $tabRekapQuery = \App\Support\Sqid::encodeQueryParams([
            ...$baseFilterParams,
            'tab' => 'rekap',
            'periode_mode' => $periodeMode === \App\Services\Kbm\JurnalMengajarService::PERIODE_HARIAN
                ? \App\Services\Kbm\JurnalMengajarService::PERIODE_SEMESTER
                : $periodeMode,
        ]);
        $exportQuery = \App\Support\Sqid::encodeQueryParams([
            ...$baseFilterParams,
            'periode_mode' => $isRekapTab && $periodeMode === \App\Services\Kbm\JurnalMengajarService::PERIODE_HARIAN
                ? \App\Services\Kbm\JurnalMengajarService::PERIODE_SEMESTER
                : $periodeMode,
        ]);
    @endphp

    <div class="jm-wrap">
        <div class="jm-header">
            <div class="jm-title-wrap">
                <div class="jm-icon">
                    <i class="fa fa-book-open"></i>
                </div>
                <div>
                    <h1 class="jm-title">
                        <span>Jurnal Mengajar KBM</span>
                        <span class="jm-pill">Unit SD &bull; {{ $peranDiKelas ?: 'Admin' }}</span>
                    </h1>
                    <div class="jm-sub">
                        @if ($selectedTahunAjaran)
                            {{ $selectedTahunAjaran->full_label }}
                        @else
                            Tahun Ajaran belum aktif
                        @endif
                        @if ($selectedKelas)
                            &bull; Kelas <strong style="color: #0f172a;">{{ $selectedKelas->nama_kelas }}</strong>
                        @endif
                    </div>
                </div>
            </div>

            <div class="jm-header-actions">
                @if ($isWaliPortal || $isGuruMapelPortal)
                    <a href="{{ route($isGuruMapelPortal ? 'guru-mapel.dashboard' : 'wali-kelas.dashboard', $isWaliPortal && $selectedKelas ? ['kelas_id' => $selectedKelas->sqid] : []) }}"
                        class="jm-btn jm-btn-light">
                        <i class="fa fa-arrow-left"></i> Dashboard
                    </a>
                @endif

                @if ($isEligible ?? false)
                    @can('create', \App\Models\Admin\Kbm\JurnalMengajar::class)
                        <a href="{{ route($routePrefix.'.create', \App\Support\Sqid::encodeQueryParams(array_filter([
                            'kelas_id' => $selectedKelas?->id,
                            'tanggal' => $selectedDateString,
                        ]))) }}"
                            class="jm-btn jm-btn-primary">
                            <i class="fa fa-plus"></i> Catat Jurnal / Inval
                        </a>
                    @endcan
                @endif
            </div>
        </div>

        @if (! ($isEligible ?? false) && $isAdminPortal)
            <div class="card border-0 shadow-sm p-4" style="border-radius: 14px; background: #fffbeb; border: 1px solid #fde68a;">
                <div class="small font-weight-bold" style="color: #92400e;">
                    <i class="fa fa-info-circle mr-1"></i>
                    Modul Jurnal Mengajar KBM saat ini aktif khusus jenjang <strong>SD</strong>. Pilih unit SD pada switcher sebelah kiri atau pastikan Tahun Ajaran SD tersedia.
                </div>
            </div>
        @else
            @if ($isWaliPortal && $kelasOptions->count() > 1)
                <div class="jm-switcher">
                    <span class="small font-weight-bold" style="color: #64748b; margin-right: 0.25rem;">Kelas Binaan SD:</span>
                    @foreach ($kelasOptions as $kelasOpt)
                        <a href="{{ route($routePrefix.'.index', \App\Support\Sqid::encodeQueryParams([
                            'kelas_id' => $kelasOpt->id,
                            'tanggal' => $filters['tanggal'] ?? $selectedDateString,
                        ])) }}"
                            class="jm-class-chip {{ (int) ($selectedKelas?->id ?? 0) === (int) $kelasOpt->id ? 'is-active' : '' }}">
                            {{ $kelasOpt->nama_kelas }}
                        </a>
                    @endforeach
                </div>
            @endif

            <!-- KPI RINGKAS -->
            <div class="jm-kpi-grid">
                <div class="jm-kpi-card">
                    <div class="jm-kpi-label">Total Jurnal KBM</div>
                    <div class="jm-kpi-val">{{ $summary['total_jurnal'] ?? 0 }}</div>
                    <div class="jm-kpi-foot">
                        {{ $summary['terlaksana'] ?? 0 }} terlaksana &bull;
                        {{ $summary['inval'] ?? 0 }} inval &bull;
                        {{ $summary['tugas_mandiri'] ?? 0 }} tugas
                    </div>
                </div>

                <div class="jm-kpi-card">
                    <div class="jm-kpi-label">Jadwal Tanggal Ini</div>
                    <div class="jm-kpi-val" style="color: #ea580c;">
                        {{ $summary['agenda_terisi'] ?? 0 }} / {{ $summary['agenda_total'] ?? 0 }}
                    </div>
                    <div class="jm-kpi-foot">
                        @if ($isAdminPortal)
                            {{ $summary['kelas_belum_jurnal'] ?? 0 }} kelas SD belum isi jurnal
                        @else
                            {{ $summary['agenda_belum'] ?? 0 }} sesi belum diisi ({{ $selectedDate->format('d/m') }})
                        @endif
                    </div>
                </div>

                <div class="jm-kpi-card">
                    <div class="jm-kpi-label">Keterlambatan Guru</div>
                    <div class="jm-kpi-val" style="color: {{ ($summary['guru_terlambat'] ?? 0) > 0 ? '#dc2626' : '#059669' }};">
                        {{ $summary['guru_terlambat'] ?? 0 }} <span style="font-size: 0.8rem; font-weight: 600;">sesi</span>
                    </div>
                    <div class="jm-kpi-foot">
                        Akumulasi {{ $summary['total_telat_menit'] ?? 0 }} menit (khusus guru)
                    </div>
                </div>

                <div class="jm-kpi-card">
                    <div class="jm-kpi-label">Kejadian Siswa Saat KBM</div>
                    <div class="jm-kpi-val" style="color: #0284c7;">
                        {{ $summary['kejadian_siswa'] ?? 0 }}
                    </div>
                    <div class="jm-kpi-foot">
                        {{ $summary['izin_pulang'] ?? 0 }} izin pulang &bull;
                        {{ $summary['sakit_sesi'] ?? 0 }} sakit sesi &bull;
                        {{ ($summary['izin_kegiatan'] ?? 0) + ($summary['alpa_sesi'] ?? 0) }} lain
                    </div>
                </div>
            </div>

            <!-- TAB NAVIGASI & EXPORT -->
            <div class="jm-toolbar-row">
                <div class="jm-tabs" role="tablist">
                    <a href="{{ route($routePrefix.'.index', $tabAktivitasQuery) }}"
                        class="jm-tab-btn {{ ! $isRekapTab ? 'is-active' : '' }}" role="tab"
                        aria-selected="{{ ! $isRekapTab ? 'true' : 'false' }}">
                        <i class="fa fa-calendar-day"></i>
                        <span>Aktivitas &amp; Catatan KBM</span>
                    </a>
                    <a href="{{ route($routePrefix.'.index', $tabRekapQuery) }}"
                        class="jm-tab-btn {{ $isRekapTab ? 'is-active' : '' }}" role="tab"
                        aria-selected="{{ $isRekapTab ? 'true' : 'false' }}">
                        <i class="fa fa-chart-bar"></i>
                        <span>Rekap Semester</span>
                    </a>
                </div>

                <div class="jm-header-actions">
                    <span class="jm-pill" style="background: #f8fafc; border-color: #cbd5e1; color: #334155;">
                        <i class="fa fa-calendar-alt mr-1"></i> {{ $periodLabel }}
                    </span>
                    <a href="{{ route($routePrefix.'.export-excel', $exportQuery) }}" class="jm-btn jm-btn-sm jm-btn-excel">
                        <i class="fa fa-file-excel"></i> Export Excel
                    </a>
                    <a href="{{ route($routePrefix.'.export-pdf', $exportQuery) }}" target="_blank" class="jm-btn jm-btn-sm jm-btn-pdf">
                        <i class="fa fa-file-pdf"></i> Export PDF
                    </a>
                </div>
            </div>

            <!-- FILTER BAR -->
            <div class="jm-card">
                <form method="GET" action="{{ route($routePrefix.'.index') }}" class="jm-filter-form">
                    <input type="hidden" name="tab" value="{{ $activeTab }}">

                    @if ($isAdminPortal)
                        <div class="jm-filter-field">
                            <label class="jm-filter-label" for="jm_ta">Tahun Ajaran</label>
                            <select name="tahun_ajaran_id" id="jm_ta" class="form-control form-control-sm">
                                @foreach ($tahunAjaranOptions as $taOpt)
                                    <option value="{{ $taOpt->sqid }}" @selected((string) ($filters['tahun_ajaran_id'] ?? '') === (string) $taOpt->id)>
                                        {{ $taOpt->full_label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    @if ($isAdminPortal || $isGuruMapelPortal)
                        <div class="jm-filter-field">
                            <label class="jm-filter-label" for="jm_kelas">Kelas SD</label>
                            <select name="kelas_id" id="jm_kelas" class="form-control form-control-sm">
                                <option value="">Semua Kelas SD</option>
                                @foreach ($kelasOptions as $kelasOpt)
                                    <option value="{{ $kelasOpt->sqid }}" @selected((string) ($filters['kelas_id'] ?? '') === (string) $kelasOpt->id)>
                                        {{ $kelasOpt->nama_kelas }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($selectedKelas)
                        <input type="hidden" name="kelas_id" value="{{ $selectedKelas->sqid }}">
                    @endif

                    @if ($isAdminPortal && $guruOptions->isNotEmpty())
                        <div class="jm-filter-field">
                            <label class="jm-filter-label" for="jm_guru">Guru Pengajar</label>
                            <select name="pengajar_nipy" id="jm_guru" class="form-control form-control-sm">
                                <option value="">Semua Guru</option>
                                @foreach ($guruOptions as $guruOpt)
                                    <option value="{{ $guruOpt->nipy }}" @selected((string) ($filters['pengajar_nipy'] ?? '') === (string) $guruOpt->nipy)>
                                        {{ $guruOpt->nama_gelar }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="jm-filter-field">
                        <label class="jm-filter-label" for="jm_periode_mode">Periode Data</label>
                        <select name="periode_mode" id="jm_periode_mode" class="form-control form-control-sm">
                            <option value="semester" @selected($periodeMode === \App\Services\Kbm\JurnalMengajarService::PERIODE_SEMESTER)>
                                1 Semester Penuh
                            </option>
                            <option value="bulanan" @selected($periodeMode === \App\Services\Kbm\JurnalMengajarService::PERIODE_BULANAN)>
                                Per Bulan
                            </option>
                            <option value="harian" @selected($periodeMode === \App\Services\Kbm\JurnalMengajarService::PERIODE_HARIAN)>
                                Per Tanggal
                            </option>
                        </select>
                    </div>

                    <div class="jm-filter-field" id="jmBulanGroup" style="{{ $periodeMode === \App\Services\Kbm\JurnalMengajarService::PERIODE_BULANAN ? '' : 'display: none;' }}">
                        <label class="jm-filter-label" for="jm_bulan">Bulan (Semester)</label>
                        <select name="bulan" id="jm_bulan" class="form-control form-control-sm">
                            @foreach ($monthOptions as $mKey => $mLabel)
                                <option value="{{ $mKey }}" @selected(($filters['bulan'] ?? '') === $mKey)>
                                    {{ $mLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="jm-filter-field" id="jmTanggalGroup" style="{{ ($periodeMode === \App\Services\Kbm\JurnalMengajarService::PERIODE_HARIAN || ! $isRekapTab) ? '' : 'display: none;' }}">
                        <label class="jm-filter-label" for="jm_tanggal">Tanggal Jadwal / Filter</label>
                        <input type="date" name="tanggal" id="jm_tanggal" class="form-control form-control-sm"
                            value="{{ $selectedDateString }}">
                    </div>

                    <div class="jm-filter-field">
                        <label class="jm-filter-label" for="jm_status">Status KBM</label>
                        <select name="status_kbm" id="jm_status" class="form-control form-control-sm">
                            <option value="">Semua Status</option>
                            @foreach ($statusOptions as $stKey => $stLabel)
                                <option value="{{ $stKey }}" @selected(($filters['status_kbm'] ?? '') === $stKey)>
                                    {{ $stLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="jm-filter-field">
                        <label class="jm-filter-label" for="jm_search">Cari Materi / Mapel</label>
                        <input type="text" name="search" id="jm_search" class="form-control form-control-sm"
                            placeholder="Mapel, materi, guru..." value="{{ $filters['search'] ?? '' }}">
                    </div>

                    <div class="jm-filter-actions">
                        <label class="jm-check-pill" for="jm_telat">
                            <input type="checkbox" id="jm_telat" name="hanya_terlambat" value="1"
                                @checked(($filters['hanya_terlambat'] ?? '') === '1')>
                            <span>Guru Terlambat</span>
                        </label>

                        <button type="submit" class="jm-btn jm-btn-primary">
                            <i class="fa fa-filter"></i> Filter
                        </button>
                        <a href="{{ route($routePrefix.'.index', \App\Support\Sqid::encodeQueryParams(array_filter([
                            'tab' => $activeTab,
                            'kelas_id' => $isWaliPortal && $selectedKelas ? $selectedKelas->id : null,
                        ]))) }}"
                            class="jm-btn jm-btn-light">
                            Reset
                        </a>
                    </div>
                </form>
            </div>

            @if ($isRekapTab)
                @php
                    $rekapTeachers = $rekapSemester['teacherRows'] ?? collect();
                    $rekapMapels = $rekapSemester['mapelTpRows'] ?? collect();
                    $rekapStudents = $rekapSemester['studentEventRows'] ?? collect();
                    $rekapTotals = $rekapSemester['totals'] ?? ['sesi' => 0, 'jp' => 0, 'master_tp' => 0, 'covered_tp' => 0, 'progress_pct' => null];
                @endphp

                <!-- TAB 2: REKAP SEMESTER -->
                <div id="jmRekapPanel">
                    @php
                        $rekapMengajarSesi = $rekapTeachers->sum(static fn ($r) => (int) ($r['mengajar_sesi'] ?? $r['total_sesi'] ?? 0));
                        $rekapMengajarJp = $rekapTeachers->sum(static fn ($r) => (int) ($r['mengajar_jp'] ?? $r['total_jp'] ?? 0));
                    @endphp
                    <!-- BLOK 1: REKAP GURU & KETERLAMBATAN -->
                    <div class="jm-card">
                        <div class="jm-card-head">
                            <div>
                                <h2 class="jm-card-title">
                                    <i class="fa fa-chalkboard-teacher" style="color: #ea580c;"></i>
                                    <span>1. Rekap Realisasi Mengajar &amp; Keterlambatan Guru ({{ $rekapTeachers->count() }} Guru)</span>
                                </h2>
                                <div class="jm-card-sub">
                                    Kolom <strong>Mengajar &amp; JP</strong> menghitung realisasi di kelas (Normal + Inval), terpisah dari Tugas Mandiri/Dibatalkan pada periode {{ $periodLabel }}.
                                </div>
                            </div>
                            <span class="jm-badge-soft jm-badge-neutral">
                                Mengajar: {{ $rekapMengajarSesi }} Sesi &bull; {{ $rekapMengajarJp }} JP
                            </span>
                        </div>

                        <div class="table-responsive">
                            <table class="jm-table">
                                <thead>
                                    <tr>
                                        <th style="width: 40px;">#</th>
                                        <th>Guru Pengajar</th>
                                        <th class="text-center">Mengajar</th>
                                        <th class="text-center">JP</th>
                                        <th>Kelas</th>
                                        <th class="text-center">Hari</th>
                                        <th>Status KBM</th>
                                        <th>Kehadiran &amp; Keterangan Telat</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($rekapTeachers as $tRow)
                                        @php
                                            $telatCnt = (int) ($tRow['terlambat_count'] ?? 0);
                                            $telatMin = (int) ($tRow['total_telat_menit'] ?? 0);
                                            $ketList = $tRow['keterangan_telat_list'] ?? [];
                                            $mengajarSesi = (int) ($tRow['mengajar_sesi'] ?? $tRow['total_sesi'] ?? 0);
                                            $mengajarJp = (int) ($tRow['mengajar_jp'] ?? $tRow['total_jp'] ?? 0);
                                            $kelasCount = (int) ($tRow['kelas_count'] ?? count($tRow['kelas_list'] ?? []));
                                            $hariCount = (int) ($tRow['hari_count'] ?? 0);
                                            $kelasListStr = implode(', ', $tRow['kelas_list'] ?? []);
                                        @endphp
                                        <tr>
                                            <td>{{ $loop->iteration }}</td>
                                            <td>
                                                <div style="font-weight: 700; color: #0f172a;">{{ $tRow['nama_guru'] }}</div>
                                                <div style="font-size: 0.7rem; color: #64748b;">NIPY: {{ $tRow['nipy'] }}</div>
                                            </td>
                                            <td class="text-center" style="font-weight: 800; color: #0f172a;">{{ $mengajarSesi }}</td>
                                            <td class="text-center" style="font-weight: 800; color: #c2410c;">{{ $mengajarJp }}</td>
                                            <td>
                                                <span style="font-weight: 800; color: #0f172a;">{{ $kelasCount }}</span>
                                                <span style="font-size: 0.72rem; color: #64748b;">Kelas</span>
                                                @if ($kelasListStr !== '')
                                                    <div style="font-size: 0.71rem; color: #475569;">{{ $kelasListStr }}</div>
                                                @endif
                                            </td>
                                            <td class="text-center" style="font-weight: 700; color: #0f172a;">
                                                {{ $hariCount }} <span style="font-size: 0.71rem; font-weight: 400; color: #64748b;">hari</span>
                                            </td>
                                            <td>
                                                <div class="jm-meta-badges">
                                                    <span class="badge badge-success">Normal: {{ (int) $tRow['terlaksana'] }}</span>
                                                    @if ((int) $tRow['inval'] > 0)
                                                        <span class="badge badge-warning">Inval: {{ (int) $tRow['inval'] }}</span>
                                                    @endif
                                                    @if ((int) $tRow['tugas_mandiri'] > 0)
                                                        <span class="badge badge-info">Tugas: {{ (int) $tRow['tugas_mandiri'] }}</span>
                                                    @endif
                                                    @if ((int) ($tRow['dibatalkan'] ?? 0) > 0)
                                                        <span class="badge badge-danger">Batal: {{ (int) $tRow['dibatalkan'] }}</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td>
                                                @if ($telatCnt > 0)
                                                    <span class="jm-badge-soft jm-badge-delay">
                                                        Terlambat {{ $telatCnt }}x ({{ $telatMin }}m)
                                                    </span>
                                                @else
                                                    <span class="jm-badge-soft jm-badge-ontime">
                                                        Tepat Waktu ({{ (int) $tRow['tepat_waktu'] }}x)
                                                    </span>
                                                @endif
                                                @if ($ketList !== [])
                                                    <div style="font-size: 0.72rem; color: #475569; margin-top: 0.25rem;">
                                                        @foreach ($ketList as $ketItem)
                                                            <div>&bull; {{ $ketItem }}</div>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center p-4" style="color: #64748b;">
                                                Belum ada data pelaksanaan guru pada periode ini.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- BLOK 2: PROGRES MAPEL & TP VS MASTER TP -->
                    <div class="jm-card">
                        <div class="jm-card-head">
                            <div>
                                <h2 class="jm-card-title">
                                    <i class="fa fa-bullseye" style="color: #2563eb;"></i>
                                    <span>2. Realisasi &amp; Progres Tujuan Pembelajaran (TP vs Master TP)</span>
                                </h2>
                                <div class="jm-card-sub">
                                    Perbandingan TP yang sudah diajarkan di jurnal terhadap seluruh Master TP aktif jenjang SD.
                                </div>
                            </div>
                            <span class="jm-badge-soft jm-badge-tp">
                                Total Progres TP: {{ (int) ($rekapTotals['covered_tp'] ?? 0) }} / {{ (int) ($rekapTotals['master_tp'] ?? 0) }} TP
                                @if (($rekapTotals['progress_pct'] ?? null) !== null)
                                    ({{ $rekapTotals['progress_pct'] }}%)
                                @endif
                            </span>
                        </div>

                        <div class="table-responsive">
                            <table class="jm-table">
                                <thead>
                                    <tr>
                                        <th style="width: 40px;">#</th>
                                        <th>Kelas</th>
                                        <th>Mata Pelajaran / Kegiatan</th>
                                        <th>Pertemuan</th>
                                        <th>Total JP</th>
                                        <th>Progres TP</th>
                                        <th>TP Sudah &amp; Belum Diajarkan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($rekapMapels as $mRow)
                                        @php
                                            $mPct = $mRow['progress_tp_pct'];
                                            $coveredCodes = $mRow['covered_tp_codes'] ?? [];
                                            $uncoveredCodes = $mRow['uncovered_tp_codes'] ?? [];
                                        @endphp
                                        <tr>
                                            <td>{{ $loop->iteration }}</td>
                                            <td style="font-weight: 700; color: #0f172a;">{{ $mRow['kelas_nama'] }}</td>
                                            <td>
                                                <div style="font-weight: 700; color: #0f172a;">{{ $mRow['mapel_nama'] }}</div>
                                                <div style="font-size: 0.7rem; color: #64748b;">{{ $mRow['mapel_singkatan'] }}</div>
                                            </td>
                                            <td style="font-weight: 700;">{{ (int) $mRow['total_pertemuan'] }}x</td>
                                            <td>{{ (int) $mRow['total_jp'] }} JP</td>
                                            <td>
                                                @if (! empty($mRow['is_non_mapel']))
                                                    <span style="color: #94a3b8; font-size: 0.74rem;">Non-Mapel</span>
                                                @elseif ((int) $mRow['master_tp_count'] === 0)
                                                    <span style="color: #94a3b8; font-size: 0.74rem;">Belum ada Master TP</span>
                                                @else
                                                    <div class="jm-progress-wrap">
                                                        <div style="font-weight: 800; font-size: 0.76rem; color: #0f172a;">
                                                            {{ (int) $mRow['covered_tp_count'] }} / {{ (int) $mRow['master_tp_count'] }} TP ({{ $mPct }}%)
                                                        </div>
                                                        <div class="jm-progress-track">
                                                            <div class="jm-progress-fill" style="width: {{ min(100, (float) $mPct) }}%;"></div>
                                                        </div>
                                                    </div>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($coveredCodes === [] && $uncoveredCodes === [])
                                                    <span style="color: #94a3b8;">&mdash;</span>
                                                @else
                                                    <div class="jm-meta-badges">
                                                        @foreach ($coveredCodes as $cCode)
                                                            <span class="jm-tp-chip-ok" title="Sudah diajarkan">✓ {{ $cCode }}</span>
                                                        @endforeach
                                                        @foreach ($uncoveredCodes as $uCode)
                                                            <span class="jm-tp-chip-pending" title="Belum tercatat diajarkan">{{ $uCode }}</span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="text-center p-4" style="color: #64748b;">
                                                Belum ada data realisasi mapel &amp; TP pada periode ini.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- BLOK 3: REKAP KEJADIAN SISWA SAAT KBM -->
                    <div class="jm-card">
                        <div class="jm-card-head">
                            <div>
                                <h2 class="jm-card-title">
                                    <i class="fa fa-user-injured" style="color: #0284c7;"></i>
                                    <span>3. Rekap Kejadian Kehadiran Siswa Saat Jam KBM ({{ $rekapStudents->count() }} Siswa)</span>
                                </h2>
                                <div class="jm-card-sub">
                                    Menampilkan siswa yang mengalami izin pulang, sakit di tengah KBM, dispensasi, atau alpa sesi (tanpa mengubah presensi pagi).
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="jm-table">
                                <thead>
                                    <tr>
                                        <th style="width: 40px;">#</th>
                                        <th>Siswa</th>
                                        <th>Kelas</th>
                                        <th>Sakit Sesi</th>
                                        <th>Izin Pulang</th>
                                        <th>Dispensasi</th>
                                        <th>Alpa Sesi</th>
                                        <th>Total</th>
                                        <th>Kejadian Terakhir &amp; Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($rekapStudents as $sRow)
                                        <tr>
                                            <td>{{ $loop->iteration }}</td>
                                            <td>
                                                <div style="font-weight: 700; color: #0f172a;">{{ $sRow['nama_lengkap'] }}</div>
                                                <div style="font-size: 0.7rem; color: #64748b;">NIS: {{ $sRow['nis'] }}</div>
                                            </td>
                                            <td>{{ $sRow['kelas_nama'] }}</td>
                                            <td>{{ (int) $sRow['sakit_sesi'] }}</td>
                                            <td style="font-weight: 800; color: #0284c7;">{{ (int) $sRow['izin_pulang'] }}</td>
                                            <td>{{ (int) $sRow['izin_kegiatan'] }}</td>
                                            <td style="color: {{ (int) $sRow['alpa_sesi'] > 0 ? '#dc2626' : '#334155' }};">{{ (int) $sRow['alpa_sesi'] }}</td>
                                            <td style="font-weight: 800; color: #0f172a;">{{ (int) $sRow['total_kejadian'] }}x</td>
                                            <td style="font-size: 0.74rem; color: #475569;">
                                                <strong>{{ $sRow['latest_tanggal'] }}</strong> &bull; {{ $sRow['latest_detail'] }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9" class="text-center p-4" style="color: #64748b;">
                                                Tidak ada siswa dengan kejadian khusus (izin pulang / sakit saat KBM) pada periode ini.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @else
            <!-- AGENDA JADWAL HARI TERPILIH (1-KLIK ISI JURNAL) -->
            <div class="jm-card">
                <div class="jm-card-head">
                    <div>
                        <h2 class="jm-card-title">
                            <i class="fa fa-calendar-check" style="color: #ea580c;"></i>
                            <span>Jadwal KBM &bull; {{ $selectedDateLabel }}</span>
                        </h2>
                        <div class="jm-card-sub">
                            Jam yang berurutan pada mapel sama otomatis digabung menjadi 1 blok sesi agar cukup 1x pengisian jurnal.
                        </div>
                    </div>
                </div>

                @if ($selectedDate->dayOfWeekIso > 5)
                    <div class="p-4 text-center" style="color: #64748b; font-size: 0.82rem;">
                        <i class="fa fa-coffee mr-1"></i> Tanggal terpilih jatuh pada akhir pekan (Sabtu/Minggu). Pilih hari Senin–Jumat untuk melihat blok jadwal reguler, atau klik <strong>Catat Jurnal / Inval</strong> bila ada sesi tambahan.
                    </div>
                @elseif ($agendaBlocks->isEmpty())
                    <div class="p-4 text-center" style="color: #64748b; font-size: 0.82rem;">
                        Tidak ada jadwal KBM terjadwal sesuai filter pada hari ini.
                    </div>
                @else
                    <div class="jm-agenda-grid">
                        @foreach ($agendaBlocks as $block)
                            @php
                                $slot = $block['primary'];
                                $slotJurnal = $block['jurnal'] ?? null;
                                $isOtherTeacherSlot = (bool) ($block['isOtherTeacherSlot'] ?? false);
                                $slotKelas = $slot->relationLoaded('kelas') ? $slot->kelas : null;
                                $slotGuru = $slot->relationLoaded('guru') ? $slot->guru : null;
                            @endphp
                            <div class="jm-agenda-item {{ $slotJurnal ? 'is-filled' : '' }}">
                                <div>
                                    <div class="jm-agenda-top">
                                        <span class="jm-badge-soft jm-badge-neutral">
                                            {{ $block['jamRangeLabel'] }} &bull; {{ $block['span'] }} JP
                                        </span>
                                        @if ($slotJurnal)
                                            <span class="badge badge-success">
                                                <i class="fa fa-check"></i> Sudah Diisi
                                            </span>
                                        @else
                                            <span class="badge badge-warning">
                                                Belum Diisi
                                            </span>
                                        @endif
                                    </div>

                                    <div style="font-weight: 800; font-size: 0.92rem; color: #0f172a; line-height: 1.3;">
                                        {{ $slot->judul_tampil }}
                                    </div>

                                    <div style="font-size: 0.74rem; color: #64748b; margin-top: 0.3rem; line-height: 1.4;">
                                        Kelas <strong style="color: #0f172a;">{{ $slotKelas?->nama_kelas ?? '-' }}</strong>
                                        &bull; {{ $block['rentangWaktu'] }}
                                        @if ($slotGuru)
                                            <br>Guru Jadwal: {{ $slotGuru->nama_gelar }}
                                        @endif
                                    </div>
                                </div>

                                <div class="jm-agenda-foot">
                                    @if ($slotJurnal)
                                        <div class="jm-meta-badges">
                                            @if ($slotJurnal->is_guru_terlambat)
                                                <span class="jm-badge-soft jm-badge-delay">
                                                    <i class="fa fa-clock"></i> Telat {{ $slotJurnal->keterlambatan_guru_menit }}m
                                                </span>
                                            @endif
                                            @if ($slotJurnal->relationLoaded('presensiSesi') && $slotJurnal->presensiSesi->isNotEmpty())
                                                <span class="jm-badge-soft jm-badge-tp">
                                                    {{ $slotJurnal->presensiSesi->count() }} kondisi siswa
                                                </span>
                                            @endif
                                        </div>

                                        <div class="jm-meta-badges">
                                            <a href="{{ route($routePrefix.'.show', $slotJurnal) }}" class="jm-btn jm-btn-sm jm-btn-light">
                                                Detail
                                            </a>
                                            @can('update', $slotJurnal)
                                                <a href="{{ route($routePrefix.'.edit', $slotJurnal) }}" class="jm-btn jm-btn-sm jm-btn-warn">
                                                    <i class="fa fa-pen"></i> Edit
                                                </a>
                                            @endcan
                                        </div>
                                    @else
                                        <span style="font-size: 0.71rem; color: #64748b;">
                                            {{ $isOtherTeacherSlot ? 'Diampu guru mapel' : 'Siap dicatat' }}
                                        </span>

                                        @can('create', [\App\Models\Admin\Kbm\JurnalMengajar::class, $slotKelas])
                                            <a href="{{ route($routePrefix.'.create', \App\Support\Sqid::encodeQueryParams(array_filter([
                                                'jadwal_pelajaran_id' => $slot->id,
                                                'kelas_id' => $slotKelas?->id,
                                                'tanggal' => $selectedDateString,
                                                'jam_mulai_ke' => $block['jamMulaiKe'],
                                                'jam_selesai_ke' => $block['jamSelesaiKe'],
                                                'mode' => $isOtherTeacherSlot ? 'inval' : null,
                                            ]))) }}"
                                                class="jm-btn jm-btn-sm {{ $isOtherTeacherSlot ? 'jm-btn-inval' : 'jm-btn-primary' }}">
                                                <i class="fa fa-{{ $isOtherTeacherSlot ? 'user-shield' : 'edit' }}"></i>
                                                {{ $isOtherTeacherSlot ? 'Isi sebagai Inval' : 'Isi Jurnal' }}
                                            </a>
                                        @endcan
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- DAFTAR / RIWAYAT JURNAL KBM -->
            <div class="jm-card">
                <div class="jm-card-head">
                    <h2 class="jm-card-title">
                        <i class="fa fa-list-alt" style="color: #0284c7;"></i>
                        <span>Catatan Jurnal Mengajar ({{ $jurnalList->count() }})</span>
                    </h2>
                </div>

                @if ($jurnalList->isEmpty())
                    <div class="p-4 text-center" style="color: #64748b; font-size: 0.82rem;">
                        Belum ada catatan Jurnal Mengajar sesuai filter yang dipilih.
                    </div>
                @else
                    <div class="jm-feed">
                        @foreach ($jurnalList as $jurnal)
                            @php
                                $jKelas = $jurnal->relationLoaded('kelas') ? $jurnal->kelas : null;
                                $jPengajar = $jurnal->relationLoaded('pengajar') ? $jurnal->pengajar : null;
                                $jGuruJadwal = $jurnal->relationLoaded('guruJadwal') ? $jurnal->guruJadwal : null;
                                $jTps = $jurnal->relationLoaded('tujuanPembelajaran') ? $jurnal->tujuanPembelajaran : collect();
                                $jPresensi = $jurnal->relationLoaded('presensiSesi') ? $jurnal->presensiSesi : collect();
                                $cardStateClass = $jurnal->is_guru_terlambat
                                    ? 'is-delay'
                                    : ($jurnal->status_kbm === \App\Models\Admin\Kbm\JurnalMengajar::STATUS_INVAL ? 'is-inval' : '');
                            @endphp
                            <div class="jm-entry-card {{ $cardStateClass }}">
                                <div class="jm-entry-head">
                                    <div>
                                        <div class="jm-meta-badges">
                                            <span class="badge badge-dark">{{ $jurnal->tanggal_formatted }}</span>
                                            <span class="jm-badge-soft jm-badge-neutral">Kelas {{ $jKelas?->nama_kelas ?? '-' }}</span>
                                            <span class="jm-badge-soft jm-badge-neutral">{{ $jurnal->rentang_jam_label }} &bull; {{ $jurnal->jumlah_jp }} JP</span>
                                            <span class="badge {{ $jurnal->status_kbm_badge_class }}">{{ $jurnal->status_kbm_label }}</span>

                                            @if ($jurnal->is_guru_terlambat)
                                                <span class="jm-badge-soft jm-badge-delay">
                                                    <i class="fa fa-clock"></i> Guru {{ $jurnal->keterlambatan_label }}
                                                </span>
                                            @else
                                                <span class="jm-badge-soft jm-badge-ontime">
                                                    <i class="fa fa-check-circle"></i> Guru Tepat Waktu
                                                </span>
                                            @endif
                                        </div>

                                        <h5 style="font-weight: 800; color: #0f172a; font-size: 0.98rem; margin: 0.55rem 0 0.25rem;">
                                            {{ $jurnal->judul_tampil }}
                                        </h5>

                                        <div style="font-size: 0.76rem; color: #64748b;">
                                            Pengajar: <strong style="color: #0f172a;">{{ $jPengajar?->nama_gelar ?? ($jurnal->pengajar_nipy ?: '-') }}</strong>
                                            @if ($jurnal->status_kbm === \App\Models\Admin\Kbm\JurnalMengajar::STATUS_INVAL && $jGuruJadwal)
                                                &bull; Menggantikan: <strong style="color: #0f172a;">{{ $jGuruJadwal->nama_gelar }}</strong>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="jm-meta-badges">
                                        <a href="{{ route($routePrefix.'.show', $jurnal) }}" class="jm-btn jm-btn-sm jm-btn-light">
                                            <i class="fa fa-eye"></i> Detail
                                        </a>
                                        @can('update', $jurnal)
                                            <a href="{{ route($routePrefix.'.edit', $jurnal) }}" class="jm-btn jm-btn-sm jm-btn-warn">
                                                <i class="fa fa-pen"></i> Edit
                                            </a>
                                        @endcan
                                        @can('delete', $jurnal)
                                            <form method="POST" action="{{ route($routePrefix.'.destroy', $jurnal) }}"
                                                class="d-inline js-jm-delete-form" style="margin: 0;">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="jm-btn jm-btn-sm jm-btn-danger" title="Hapus Jurnal">
                                                    <i class="fa fa-trash"></i>
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                </div>

                                @if ($jurnal->is_guru_terlambat && filled($jurnal->keterangan_keterlambatan_guru))
                                    <div class="jm-delay-box">
                                        <strong>Keterangan Keterlambatan Guru:</strong> {{ $jurnal->keterangan_keterlambatan_guru }}
                                    </div>
                                @endif

                                <div class="jm-entry-materi">
                                    <strong>Materi:</strong> {{ $jurnal->ringkasan_materi }}
                                </div>

                                @if (filled($jurnal->tugas_pr) || filled($jurnal->catatan_kbm))
                                    <div class="jm-entry-notes">
                                        @if (filled($jurnal->tugas_pr))
                                            <span><strong style="color: #334155;">Tugas/PR:</strong> {{ $jurnal->tugas_pr }}</span>
                                        @endif
                                        @if (filled($jurnal->catatan_kbm))
                                            <span><strong style="color: #334155;">Catatan:</strong> {{ $jurnal->catatan_kbm }}</span>
                                        @endif
                                    </div>
                                @endif

                                @if ($jTps->isNotEmpty() || $jPresensi->isNotEmpty())
                                    <div class="jm-entry-footer-tags">
                                        @foreach ($jTps as $tp)
                                            <span class="jm-badge-soft jm-badge-tp" title="{{ $tp->tujuan_pembelajaran }}">
                                                TP: {{ $tp->kode_tp }}
                                            </span>
                                        @endforeach

                                        @foreach ($jPresensi as $ps)
                                            @php
                                                $psStudent = $ps->relationLoaded('anggotaKelas') && $ps->anggotaKelas?->relationLoaded('siswa')
                                                    ? $ps->anggotaKelas->siswa
                                                    : null;
                                            @endphp
                                            <span class="badge {{ $ps->status_sesi_badge_class }}" title="{{ $ps->keterangan }}">
                                                {{ $psStudent?->nama_lengkap ?? 'Siswa' }}: {{ $ps->status_sesi_label }}
                                                @if (filled($ps->keterangan))
                                                    ({{ $ps->keterangan }})
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
            @endif
        @endif
    </div>
@endsection

@push('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const periodeModeSelect = document.getElementById('jm_periode_mode');
            const bulanGroup = document.getElementById('jmBulanGroup');
            const tanggalGroup = document.getElementById('jmTanggalGroup');
            const isRekapTab = @json($isRekapTab);

            function syncPeriodeInputs() {
                if (!periodeModeSelect) {
                    return;
                }
                const mode = periodeModeSelect.value;
                if (bulanGroup) {
                    bulanGroup.style.display = mode === 'bulanan' ? '' : 'none';
                }
                if (tanggalGroup) {
                    tanggalGroup.style.display = (mode === 'harian' || !isRekapTab) ? '' : 'none';
                }
            }

            if (periodeModeSelect) {
                periodeModeSelect.addEventListener('change', syncPeriodeInputs);
                syncPeriodeInputs();
            }

            document.querySelectorAll('.js-jm-delete-form').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: 'Hapus Jurnal Mengajar?',
                            text: 'Catatan jurnal beserta presensi khusus sesi ini akan dihapus.',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#dc2626',
                            cancelButtonColor: '#64748b',
                            confirmButtonText: 'Ya, Hapus',
                            cancelButtonText: 'Batal'
                        }).then(function (result) {
                            if (result.isConfirmed) {
                                form.submit();
                            }
                        });
                    } else if (window.confirm('Hapus jurnal mengajar ini?')) {
                        form.submit();
                    }
                });
            });
        });
    </script>
@endpush
